<?php

namespace Jovian\UIToolkits\Appkit\Windowing;

use Closure;
use NSDate;
use NSRect;
use NSView;
use NSEvent;
use NSPoint;
use NSScreen;
use NSTimer;
use Throwable;
use NSRunLoop;
use ObjCTarget;
use NSWindow;
use CFRunLoop;
use CFRunLoopObserver;
use NSEventMask;
use NSEventType;
use ObjCFocusView;
use ObjCStageWindow;
use CFFileDescriptor;
use NSWindowStyleMask;
use NSBackingStoreType;
use NSApplicationActivationPolicy;
use Surface\Drawing\ShaderSurface;
use Surface\Windowing\WindowingAPI;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\WindowPlace;
use Jovian\UIToolkits\Appkit\Contracts\AppkitWindowing;
use Jovian\UIToolkits\Appkit\Concerns\NSApplicationManagement;
use NSSize;
use NSWindowCollectionBehavior;
use Surface\Contracts\Windowing\Display;

class AppkitWindowingAPI extends WindowingAPI implements AppkitWindowing
{
    use NSApplicationManagement;

    /**
     * Whether a window was shown and the application has not become active since. Activation is
     * answered asynchronously, and the window server refuses it until it has taken the application's
     * return to the regular activation policy, which it does a few turns after coming back online. While
     * this is owed, each pass of events asks again; once the application is active it stops, so a user
     * who later switches away is never pulled back.
     */
    private bool $activationOwed = false;

    /** An event is being sent, or a held call made: AppKit has the thread until it returns. */
    private bool $dispatching = false;

    /** @var list<array{Closure(): void, Closure(): void}> calls that have AppKit track the mouse, for the next pass of events to make, each with what follows it */
    private array $held = [];

    /** @var ?Closure(): ?float turns the application's loop once and answers how many seconds until it next has something due */
    private ?Closure $whileTracking = null;

    /** Called by the run loop, in its event tracking mode, each time it has nothing left and is about to wait. */
    private ?CFRunLoopObserver $trackingObserver = null;

    /** Wakes the run loop, in its event tracking mode, when the application's loop next has something due. */
    private ?NSTimer $trackingTimer = null;

    private ?ObjCTarget $trackingTarget = null;

    /** A turn is being made from inside AppKit's tracking loop. */
    private bool $turning = false;

    /** What a turn made while tracking threw: thrown again once AppKit has handed the thread back. */
    private ?Throwable $trackingFailure = null;

    public function finishLaunching(): void
    {
        $this->application()->finishLaunching();
    }

    /**
     * Keeps the application's loop turning while AppKit tracks the mouse. A slider being dragged, a
     * window being resized and an open menu are each followed by a loop of AppKit's own, inside
     * sendEvent, in the run loop's event tracking mode; until the mouse is let go, processEvents does
     * not return and the application's loop does not turn.
     *
     * An observer in that mode is called each time the run loop has handled what it had and is about
     * to wait: the application's loop takes its turn there, so what a dragged control reported is heard
     * before AppKit asks for the next mouse event. A timer in the same mode is moved, after every turn,
     * to when the application's loop next has something due, and wakes the run loop for it. Outside
     * tracking neither runs.
     *
     * @param Closure(): ?float $turn turns the application's loop once, without waiting, and answers the
     *                                seconds until it next has something due; null for nothing due
     */
    public function whileTracking(Closure $turn): void
    {
        $this->whileTracking = $turn;

        if(is_null($this->trackingObserver))
        {
            $this->trackingObserver = CFRunLoopObserver::create(null, kCFRunLoopBeforeWaiting, true, 0, function(): void {
                $this->turnWhileTracking();
            });
            CFRunLoop::getMain()->addObserver($this->trackingObserver, NSEventTrackingRunLoopMode);

            $this->trackingTarget = new ObjCTarget(function(): void {
                $this->turnWhileTracking();
            });
            // A repeating timer keeps its place on the run loop after it fires; its interval is never waited
            // out, since every turn moves its fire date.
            $this->trackingTimer = NSTimer::timerWithTimeIntervalTargetSelectorUserInfoRepeats(
                86400.0, $this->trackingTarget, ObjCTarget::ACTION, null, true,
            );
            NSRunLoop::mainRunLoop()->addTimerForMode($this->trackingTimer, NSEventTrackingRunLoopMode);
        }
    }

    /**
     * Stops turning the loop while tracking: the observer and the timer are taken off the run loop.
     */
    public function stopTracking(): void
    {
        $this->trackingObserver?->invalidate();
        $this->trackingObserver = null;
        $this->trackingTimer?->invalidate();
        $this->trackingTimer = null;
        $this->trackingTarget = null;
        $this->whileTracking = null;
        $this->held = [];
    }

    /**
     * One turn of the application's loop from inside AppKit's tracking loop, then the timer moved to
     * when the loop is next due. A turn already under way is not entered again, and what a turn throws
     * is kept for processEvents to throw, since an exception cannot cross AppKit's frames.
     */
    private function turnWhileTracking(): void
    {
        if($this->turning || !$this->dispatching || is_null($this->whileTracking) || !is_null($this->trackingFailure))
        {
            return;
        }

        $this->turning = true;

        try
        {
            $due = ($this->whileTracking)();
            $this->trackingTimer?->setFireDate(is_null($due) ? NSDate::distantFuture() : NSDate::dateWithTimeIntervalSinceNow(max(0.0, $due)));
        }
        catch(Throwable $failure)
        {
            $this->trackingFailure = $failure;
        }
        finally
        {
            $this->turning = false;
        }
    }

    /**
     * Keeps a call that has AppKit track the mouse until it is done, as popping up a menu does, for
     * processEvents to make once it has sent the events that wait. The application's loop turns while
     * AppKit tracks only from there: made from a handler of the loop's own, such a call would stop it.
     *
     * @param Closure(): void $tracking
     * @param Closure(): void $done called after it, with the thread the application's again
     */
    public function hold(Closure $tracking, Closure $done): void
    {
        $this->held[] = [$tracking, $done];
    }

    /**
     * Gives AppKit the thread for one call, with the application's loop turning meanwhile, and then throws
     * what such a turn threw.
     *
     * @param Closure(): void $call
     */
    private function giveThread(Closure $call): void
    {
        $this->dispatching = true;

        try
        {
            $call();
        }
        finally
        {
            $this->dispatching = false;
        }

        if($failure = $this->trackingFailure)
        {
            $this->trackingFailure = null;

            throw $failure;
        }
    }

    /**
     * Sends the application every event it has waiting, makes the calls held for it, then lets its windows
     * update. Waits up to $wait seconds for the first event and not at all for the ones after it, nor while
     * a call is held. What a turn made while AppKit tracked the mouse threw is thrown here, once what held
     * the thread is done.
     */
    public function processEvents(float $wait): void
    {
        // Asked from a turn made while AppKit tracks the mouse: the events are AppKit's until it is done.
        if($this->dispatching)
        {
            return;
        }

        $application = $this->application();
        $expiration = ($this->held === []) ? NSDate::dateWithTimeIntervalSinceNow($wait) : NSDate::distantPast();

        while($event = $application->nextEventMatchingMaskUntilDateInModeDequeue(NSEventMask::ANY, $expiration, NSDefaultRunLoopMode, true))
        {
            $this->giveThread(static fn() => $application->sendEvent($event));
            $expiration = NSDate::distantPast();
        }

        // One held while these run waits for the next pass, so the application's loop has its turn between.
        for($left = count($this->held); $left > 0; $left--)
        {
            [$tracking, $done] = array_shift($this->held);

            try
            {
                $this->giveThread($tracking);
            }
            finally
            {
                $done();
            }
        }

        $application->updateWindows();
        $this->activationOwed = $this->activationOwed && !$application->isActive();

        if($this->activationOwed)
        {
            $application->activateIgnoringOtherApps(true);
        }
    }

    /**
     * Brings the window in front and makes the application the active one, as GLFW does when it focuses
     * a window it shows. activate() is cooperative from macOS 14 and is refused while the user is working
     * in another application, which leaves the window behind that application's windows. Until the
     * application is active, the activation is owed and asked for again as events are processed.
     */
    public function showWindow(NSWindow $window): bool
    {
        $window->makeKeyAndOrderFront(null);
        $this->application()->activateIgnoringOtherApps(true);
        $this->activationOwed = !$this->application()->isActive();

        return $window->isVisible();
    }

    public function closeWindow(NSWindow $window): bool
    {
        $this->activationOwed = false;
        $window->close();

        return !$window->isVisible();
    }

    public function windowIsVisible(NSWindow $window): bool
    {
        return $window->isVisible();
    }

    /**
     * Why AppKit cannot make a window to suit the surface, or null when it can. A window's content is
     * the same whatever draws on it, so AppKit has no creation switch for a named graphics API.
     */
    public function unsuited(?DrawingSurface $surface): ?string
    {
        return (($surface instanceof ShaderSurface) && !is_null($surface->api))
            ? "AppKit has no creation switch for [{$surface->api}]"
            : null;
    }

    /**
     * A hidden, centered window with these options. It may take the keyboard with or without its borders,
     * and hears the mouse move. For a surface, its whole content is one layer-backed view that takes the
     * keyboard: it has the keys AppKit would otherwise answer with a beep, and composes text when asked. For
     * widgets, the window keeps its Tab order by where they are. It is told before any is added, since AppKit
     * works the order out as a view is added to a window that is on screen.
     */
    public function createWindow(WindowOptions $options, ?DrawingSurface $surface = null): NSWindow
    {
        $style = $options->bordered
            ? NSWindowStyleMask::TITLED->value | NSWindowStyleMask::CLOSABLE->value | NSWindowStyleMask::MINIATURIZABLE->value
            : NSWindowStyleMask::BORDERLESS->value;

        if($options->resizable)
        {
            $style |= NSWindowStyleMask::RESIZABLE->value;
        }

        $window = ObjCStageWindow::initWithContentRectStyleMaskBackingDefer(
            new NSRect(0, 0, $options->width, $options->height),
            $style,
            NSBackingStoreType::BUFFERED,
            false,
        );
        $window->on('canBecomeKeyWindow', fn(): bool => true);
        $window->on('canBecomeMainWindow', fn(): bool => true);
        $window->setReleasedWhenClosed(false);
        $window->setTitle($options->title);
        $window->center();
        $this->placeWindow($window, $options->place);

        $window->setAcceptsMouseMovedEvents(true);

        if($surface)
        {
            $view = ObjCFocusView::initWithFrame(new NSRect(0, 0, $options->width, $options->height));
            $view->setWantsLayer(true);
            $view->on('acceptsFirstResponder', fn(): bool => true);
            $this->composeText($view, null);
            $window->setContentView($view);
            $window->makeFirstResponder($view);
        }
        else
        {
            $window->setAutorecalculatesKeyViewLoop(true);
        }

        return $window;
    }

    /**
     * Puts a window where it was asked to be, moved to lie within what is usable of the display that shows most
     * of it, or of the main one when none does. With no place asked for it stays as it is.
     */
    private function placeWindow(NSWindow $window, ?WindowPlace $place): void
    {
        $screens = NSScreen::screens();

        if (is_null($place) || $screens === []) {
            return;
        }

        $size = $window->frame();
        $wanted = new NSRect($place->x, $this->flip($place->y + $size->height), $size->width, $size->height);
        $shown = array_map(static fn (NSScreen $screen): float => self::shared($wanted, $screen->visibleFrame()), $screens);
        $room = $screens[(int) array_search(max($shown), $shown, true)]->visibleFrame();

        $width = min($size->width, $room->width);
        $height = min($size->height, $room->height);
        $window->setFrameDisplay(new NSRect(
            max($room->x, min($wanted->x, $room->x + $room->width - $width)),
            max($room->y, min($wanted->y, $room->y + $room->height - $height)),
            $width,
            $height,
        ), false);
    }

    /**
     * Where a window is, or null while it fills a display of its own.
     */
    public function placeOf(NSWindow $window): ?WindowPlace
    {
        if (($window->styleMask() & NSWindowStyleMask::FULL_SCREEN->value) !== 0 || NSScreen::screens() === []) {
            return null;
        }

        $frame = $window->frame();

        return new WindowPlace((int) round($frame->x), (int) round($this->flip($frame->y + $frame->height)));
    }

    /**
     * Every display, the main one first, as AppKit lists them: each screen's number, name, frame in
     * points counted from the main display's upper-left corner, scale and refresh rate.
     *
     * @return list<Display>
     */
    public function displays(): array
    {
        return array_map(fn (NSScreen $screen): Display => $this->display($screen), NSScreen::screens());
    }

    /**
     * The display the window is on, which AppKit takes as the one showing most of it; null for a
     * window that is on none.
     */
    public function displayOf(NSWindow $window): ?Display
    {
        $screen = $window->screen();

        return is_null($screen) ? null : $this->display($screen);
    }

    /**
     * Asks AppKit to take the window into its full screen, or out of it. AppKit animates the window
     * over turns of its run loop, and tells the window's delegate when it is done. A window is
     * made able to enter full screen first, since AppKit lets only a window marked for it.
     */
    public function toggleFullScreen(NSWindow $window): void
    {
        $window->setCollectionBehavior($window->collectionBehavior() | NSWindowCollectionBehavior::FULL_SCREEN_PRIMARY->value);
        $window->toggleFullScreen(null);
    }

    /**
     * Makes the window bare and lays it over the whole of a display, above the menu bar, and answers
     * what it was, for uncover() to put back. The display keeps its own mode.
     *
     * @return array{style: int, frame: NSRect, level: int}
     */
    public function cover(NSWindow $window, ?Display $display): array
    {
        $was = ['style' => $window->styleMask(), 'frame' => $window->frame(), 'level' => $window->level()];
        $screen = $this->screen($display) ?? $window->screen() ?? NSScreen::screens()[0];

        $window->setStyleMask(NSWindowStyleMask::BORDERLESS->value);
        $window->setLevel(NSMainMenuWindowLevel + 1);
        $window->setFrameDisplay($screen->frame(), true);

        return $was;
    }

    /**
     * Puts back the border, the place, the size and the level cover() took.
     *
     * @param array{style: int, frame: NSRect, level: int} $was
     */
    public function uncover(NSWindow $window, array $was): void
    {
        $window->setStyleMask($was['style']);
        $window->setLevel($was['level']);
        $window->setFrameDisplay($was['frame'], true);
    }

    /**
     * Moves the window onto a display, keeping its size, when it is on another.
     */
    public function moveOnto(NSWindow $window, Display $display): void
    {
        $screen = $this->screen($display);

        if (is_null($screen) || ($this->displayOf($window)?->id === $display->id)) {
            return;
        }

        $room = $screen->visibleFrame();
        $frame = $window->frame();
        $window->setFrameOrigin(new NSPoint($room->x, $room->y + max(0.0, $room->height - $frame->height)));
    }

    public function resize(NSWindow $window, int $width, int $height): void
    {
        $window->setContentSize(new NSSize((float) $width, (float) $height));
    }

    private function display(NSScreen $screen): Display
    {
        $frame = $screen->frame();

        return new Display(
            (string) ($screen->deviceDescription()['NSScreenNumber'] ?? ''),
            $screen->localizedName(),
            (int) round($frame->x),
            (int) round($this->flip($frame->y + $frame->height)),
            (int) round($frame->width),
            (int) round($frame->height),
            $screen->backingScaleFactor(),
            (float) $screen->maximumFramesPerSecond(),
        );
    }

    /**
     * AppKit's screen for a display, by the number it was listed with; null for none, and for a
     * display that is no longer attached.
     */
    private function screen(?Display $display): ?NSScreen
    {
        foreach (is_null($display) ? [] : NSScreen::screens() as $screen) {
            if ((string) ($screen->deviceDescription()['NSScreenNumber'] ?? '') === $display->id) {
                return $screen;
            }
        }

        return null;
    }

    /**
     * A height above the lower edge of the main display as one below its upper edge, or the other way round.
     * AppKit counts up from the first, which is that display, and topside counts down.
     */
    private function flip(float $y): float
    {
        return NSScreen::screens()[0]->frame()->height - $y;
    }

    /**
     * The area two rectangles share.
     */
    private static function shared(NSRect $one, NSRect $other): float
    {
        $width = min($one->x + $one->width, $other->x + $other->width) - max($one->x, $other->x);
        $height = min($one->y + $one->height, $other->y + $other->height) - max($one->y, $other->y);

        return max(0.0, $width) * max(0.0, $height);
    }

    /**
     * Has a surface's view hand each key to its input context, which composes dead keys and input
     * methods and calls $text with what is committed; with null, the view takes each key and composes
     * nothing. Either way a key is taken, so AppKit does not beep for it.
     *
     * @param \Closure(string): void|null $text
     */
    public function composeText(ObjCFocusView $view, ?\Closure $text): void
    {
        if($text)
        {
            $view->on('keyDown:', function(NSEvent $event) use ($view): bool {
                $view->interpretKeyEvents([$event]);

                return true;
            });
            $view->on('insertText:replacementRange:', function(string $inserted) use ($text): bool {
                $text($inserted);

                return true;
            });
        }
        else
        {
            $view->on('keyDown:', fn(NSEvent $event): bool => true);
            $view->off('insertText:replacementRange:');
        }

        // A command such as moveLeft: from a composed key is the application's to read from the key itself.
        $view->on('doCommandBySelector:', fn(string $selector): bool => true);
    }

    /**
     * The content view's size in pixels and the window's pixels per point.
     */
    public function measure(NSWindow $window): SurfaceGeometry
    {
        $view = $window->contentView();
        $pixels = $view?->convertRectToBacking($view->bounds());

        return new SurfaceGeometry((int) round($pixels?->width ?? 0), (int) round($pixels?->height ?? 0), $window->backingScaleFactor());
    }

    /**
     * The layer of the window's content view, which is what is drawn on.
     */
    public function nativeHandle(NSWindow $window): ?NativeHandle
    {
        $layer = $window->contentView()?->layer();

        return $layer ? new NativeHandle(NativeHandleKind::COCOA_LAYER, $layer->pointer()) : null;
    }

    /**
     * Ends the watch, which also takes its source off the run loop.
     */
    public function unwatchDescriptor(CFFileDescriptor $watch): void
    {
        $watch->invalidate();
    }

    /**
     * Arms the watch for its next report. It reports once each time it is armed.
     */
    public function armDescriptorWatch(CFFileDescriptor $watch): void
    {
        $watch->enableCallBacks(kCFFileDescriptorReadCallBack);
    }

    /**
     * Ends a wait for the next event, asked from something the run loop called meanwhile: an
     * application-defined event is put at the head of the queue.
     */
    public function endWait(): void
    {
        $event = NSEvent::otherEventWithTypeLocationModifierFlagsTimestampWindowNumberContextSubtypeData1Data2(
            NSEventType::APPLICATION_DEFINED, new NSPoint(0, 0), 0, 0.0, 0, null, 0, 0, 0,
        );

        if($event)
        {
            $this->application()->postEventAtStart($event, true);
        }
    }

    /**
     * Watches a descriptor on the current run loop. When it turns readable, the wait for the next event ends.
     *
     * @return CFFileDescriptor|null null when the watch could not be put on the run loop
     */
    public function watchDescriptor(int $descriptor): ?CFFileDescriptor
    {
        $watch = CFFileDescriptor::create(null, $descriptor, false, fn() => $this->endWait());

        $source = $watch?->createRunLoopSource(null, 0);

        if($source)
        {
            CFRunLoop::getCurrent()->addSource($source, kCFRunLoopCommonModes);
        }
        elseif($watch)
        {
            $watch->invalidate();
            $watch = null;
        }

        return $watch;
    }

    public function activationPolicy(?NSApplicationActivationPolicy $policy = null): NSApplicationActivationPolicy
   {
        if(!is_null($policy)) {
            $this->application()->setActivationPolicy($policy);
            $this->activationOwed = $this->activationOwed && ($policy == NSApplicationActivationPolicy::REGULAR);
        }

        return $this->application()->activationPolicy();
   }
}
