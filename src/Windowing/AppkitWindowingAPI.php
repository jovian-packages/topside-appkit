<?php

namespace Jovian\UIToolkits\Appkit\Windowing;

use NSDate;
use NSRect;
use NSView;
use NSEvent;
use NSPoint;
use NSWindow;
use CFRunLoop;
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
use Jovian\UIToolkits\Appkit\Contracts\AppkitWindowing;
use Jovian\UIToolkits\Appkit\Concerns\NSApplicationManagement;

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

    public function finishLaunching(): void
    {
        $this->application()->finishLaunching();
    }

    /**
     * Sends the application every event it has waiting, then lets its windows update. Waits up to $wait
     * seconds for the first event and not at all for the ones after it.
     */
    public function processEvents(float $wait): void
    {
        $application = $this->application();
        $expiration = NSDate::dateWithTimeIntervalSinceNow($wait);

        while($event = $application->nextEventMatchingMaskUntilDateInModeDequeue(NSEventMask::ANY, $expiration, NSDefaultRunLoopMode, true))
        {
            $application->sendEvent($event);
            $expiration = NSDate::distantPast();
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
     * keyboard: it has the keys AppKit would otherwise answer with a beep, and composes text when asked.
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

        return $window;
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
     * Watches a descriptor on the current run loop. When it turns readable, an application-defined event
     * is put at the head of the queue, which is what ends a wait for the next event.
     *
     * @return CFFileDescriptor|null null when the watch could not be put on the run loop
     */
    public function watchDescriptor(int $descriptor): ?CFFileDescriptor
    {
        $watch = CFFileDescriptor::create(null, $descriptor, false, function(): void {
            $event = NSEvent::otherEventWithTypeLocationModifierFlagsTimestampWindowNumberContextSubtypeData1Data2(
                NSEventType::APPLICATION_DEFINED, new NSPoint(0, 0), 0, 0.0, 0, null, 0, 0, 0,
            );

            if($event)
            {
                $this->application()->postEventAtStart($event, true);
            }
        });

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
