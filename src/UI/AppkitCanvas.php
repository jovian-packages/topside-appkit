<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use WeakMap;
use NSView;
use NSEvent;
use NSObject;
use NSString;
use NSWindow;
use NSEventMask;
use ObjCObserver;
use ObjCFocusView;
use WeakReference;
use NSTrackingArea;
use NSEventModifierFlags;
use NSTrackingAreaOptions;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Jovian\UIToolkits\Appkit\Concerns\ReadsKeyEvents;
use Jovian\UIToolkits\Appkit\Concerns\CountsFromTheTop;
use Jovian\UIToolkits\Appkit\Concerns\ReadsPointerEvents;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitAPI;
use Jovian\UIToolkits\Appkit\Input\EditingCommands;
use Jovian\UIToolkits\Appkit\Drawing\LayerPixels;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Toolkits\UI\TKCanvas;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;

/**
 * A layer-backed view hosting a drawing surface. AppKit composites the layer with the rest of the
 * window, so the canvas is clipped by a scroll view and drawn over by what is above it, whatever draws
 * on it. A surface is handed the view itself.
 *
 * Pixels a pixel surface is handed are shown as the layer's contents, through LayerPixels, as a
 * staged window shows them.
 *
 * The view is one that can take the keyboard. It answers as a plain view until the canvas is focusable, and
 * hands on keys only while the canvas listens for what they give. Each key is translated by AppKit, by the
 * person's own key bindings and input method, which answers with text or with a command.
 *
 * The pointer is the view's in the same way: it hands on the mouse events the canvas listens for, and the
 * rest go where a plain view's go. Cursor and tooltip areas are AppKit's own rectangles.
 */
class AppkitCanvas extends TKCanvas implements OutputsPixels
{
    use ReadsKeyEvents;
    use ReadsPointerEvents;
    use CountsFromTheTop;

    protected ObjCFocusView $view;

    /** Shows the pixels a pixel surface is handed as the layer's contents. */
    private LayerPixels $pixels;

    /** @var WeakMap<WindowKit, WeakReference<self>>|null the canvas that has the focus in each window */
    private static ?WeakMap $holders = null;

    /** Hears the window's first responder change, while the canvas is focusable. */
    private ?ObjCObserver $responder = null;

    /** The window whose first responder is heard. */
    private ?NSWindow $watched = null;

    /** Sees the keys let go while Command is held, which AppKit does not send to the view. */
    private ?NSObject $releases = null;

    /** Whether the view hands on presses because the canvas listens for the pointer, and not only to take the keyboard. */
    private bool $presses = false;

    /** Has AppKit report moves over the view, and the pointer coming over it and going off, while one is listened for. */
    private ?NSTrackingArea $tracking = null;

    /** @var list<array{tag: int, text: NSString}> the tooltip rectangles AppKit has, with their texts, which it does not keep itself */
    private array $shown = [];

    public function native(): NSView
    {
        return $this->view;
    }

    /**
     * A view with no size of its own: its style sizes it. It is given its layer when it has a surface
     * to host.
     */
    protected function bootstrapNative(): void
    {
        $this->view = ObjCFocusView::initWithFrame(new NSRect(0, 0, 0, 0));
        $this->pixels = new LayerPixels();

        if ($this->hosted()) {
            $this->view->setWantsLayer(true);
        }
    }

    /**
     * A view's layer is the same whatever draws on it, so AppKit has no creation switch for a named
     * graphics API.
     */
    protected function unsuited(DrawingSurface $surface): ?string
    {
        return (($surface instanceof ShaderSurface) && !is_null($surface->api))
            ? "AppKit has no creation switch for [{$surface->api}]"
            : null;
    }

    protected function realized(): bool
    {
        return !is_null($this->view->window());
    }

    /**
     * The view's size in pixels and its window's pixels per point. A pixel surface is told the format the
     * canvas shows pixels in.
     */
    protected function measure(): SurfaceGeometry
    {
        $pixels = $this->view->convertRectToBacking($this->view->bounds());

        return new SurfaceGeometry(
            (int) round($pixels->width),
            (int) round($pixels->height),
            $this->view->window()?->backingScaleFactor() ?? 1.0,
            ($this->drawingSurface() ?? $this->hosted()) instanceof PixelSurface ? PixelFormat::ARGB8888 : null,
        );
    }

    /**
     * Shows the changed rectangles as the layer's contents; with no rectangle, or at a new size, all of
     * the pixels. What could not be shown is logged with its reason.
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        $geometry = $this->drawingSurface()?->geometry();
        $layer = $this->view->layer();
        $refusal = match (true) {
            is_null($geometry) => 'it hosts no surface',
            is_null($layer) => 'its view has no layer',
            default => $this->pixels->show($layer, $geometry, $pixels, ...$changed),
        };

        if ($refusal) {
            $this->logFailure("Canvas [{$this->path()}] showed no frame: {$refusal}.");
        }

        return is_null($refusal);
    }

    /**
     * AppKit lends no pixel memory, so every surface is given the view, once it has its layer. Whoever
     * draws takes the view's layer from it, or places a view of its own in it: a layer that belongs to
     * another view does not stay in this one's.
     */
    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        return $this->view->layer() ? new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_VIEW, $this->view->pointer())) : null;
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void {}

    /**
     * The view takes a click and its place in the window's Tab order while the canvas can have the focus,
     * and the window's first responder says when it has it.
     */
    protected function applyFocusable(bool $focusable): void
    {
        $this->forgetResponder();

        if ($focusable) {
            $this->view->on('acceptsFirstResponder', fn (): bool => $this->takesFocus());
            $this->watched = $this->kit->api()->windowFor($this);
            $this->responder = new ObjCObserver(fn () => $this->responderChanged());
            $this->responder->observe($this->watched, 'firstResponder', ObjCObserver::OPTION_NEW, 0);
        } else {
            $this->view->off('acceptsFirstResponder');
        }

        $this->hearPresses($focusable);
    }

    /**
     * AppKit gives the keyboard to the view a press lands on. That can be a view a painter placed in this
     * one, which takes no keyboard: the press then comes up to this view, which takes the keyboard itself.
     * So a canvas that can have the focus hears the left button go down, whether or not it listens for it.
     */
    private function hearPresses(bool $focusable): void
    {
        if ($this->presses) {
            return;
        }

        if ($focusable) {
            $this->view->on('mouseDown:', fn (NSEvent $event): bool => $this->mouseDown($event));
        } else {
            $this->view->off('mouseDown:');
        }
    }

    /**
     * makeFirstResponder: answers true for a view that refused as well, so the window is asked who has it.
     */
    protected function applyFocus(bool $focus): bool
    {
        if ($focus !== $this->hasFocus()) {
            $this->view->window()?->makeFirstResponder($focus ? $this->view : null);
        }

        return $focus === $this->hasFocus();
    }

    /**
     * AppKit asks for the cursor rectangles anew by itself as the window or the view changes size, and as
     * the view is scrolled.
     */
    protected function applyCursors(array $cursors): void
    {
        $this->cursorStyled();
    }

    /**
     * Has AppKit ask for the cursor rectangles anew, or stop while the canvas has no cursor of its own.
     * The toolkit's API calls it when the cursor of the canvas's style changes.
     */
    public function cursorStyled(): void
    {
        $own = ($this->cursors() !== []) || !in_array($this->style()->cursor, [null, Cursor::DEFAULT], true);

        if ($own) {
            $this->view->on('resetCursorRects', fn (): bool => $this->resetCursors());
        } else {
            $this->view->off('resetCursorRects');
        }

        $this->api()->leaveCursorTo($this->uuid(), $own ? $this->view : null);
        $this->view->window()?->invalidateCursorRectsForView($this->view);
    }

    protected function applyTooltips(array $tooltips): void
    {
        $this->forgetTooltips();
        $this->tooltipStyled();
        $bounds = $this->view->bounds();

        foreach ($tooltips as $tooltip) {
            $rect = $this->placed($tooltip->rect, $bounds);

            if (!is_null($rect)) {
                $text = NSString::stringWithString($tooltip->text);
                $this->shown[] = ['tag' => $this->view->addToolTipRectOwnerUserData($rect, $text, 0), 'text' => $text];
            }
        }
    }

    /**
     * Shows the tooltip of the canvas's style, while none of its rectangles has one. The toolkit's API
     * calls it when that style changes.
     */
    public function tooltipStyled(): void
    {
        $this->view->setToolTip($this->tooltips() === [] ? $this->style()->tooltip : null);
    }

    protected function applyListening(array $events): void
    {
        $this->listenToPointer($events);
        $this->listenToKeys(array_any(
            [CanvasEvent::KEY_PRESS, CanvasEvent::KEY_RELEASE, CanvasEvent::TEXT, CanvasEvent::COMMAND],
            static fn (CanvasEvent $event): bool => in_array($event, $events, true),
        ));
    }

    /**
     * The view hands on the pointer's events that are listened for, and its tracking area is there while
     * one of them needs it. What the canvas does not take goes up the responder chain, as from any view.
     *
     * AppKit sends the drags and the release of a press to the view that got the press, wherever the
     * pointer has gone, so nothing is tracked in a loop here.
     *
     * @param list<CanvasEvent> $events
     */
    private function listenToPointer(array $events): void
    {
        $this->forgetPointer();
        $wants = static fn (CanvasEvent ...$any): bool => array_any($any, static fn (CanvasEvent $event): bool => in_array($event, $events, true));
        $this->presses = $wants(CanvasEvent::PRESS, CanvasEvent::RELEASE, CanvasEvent::MOVE);
        $this->hearPresses($this->focusable());

        if ($this->presses) {
            foreach (['mouse', 'rightMouse', 'otherMouse'] as $mouse) {
                $this->view->on("{$mouse}Down:", fn (NSEvent $event): bool => $this->mouseDown($event));
                $this->view->on("{$mouse}Dragged:", fn (NSEvent $event): bool => $this->pointerMoved(...$this->position($event), modifiers: $this->modifiers($event)));
                $this->view->on("{$mouse}Up:", fn (NSEvent $event): bool => $this->mouseUp($event));
            }
        }

        if ($wants(CanvasEvent::MOVE)) {
            $this->view->on('mouseMoved:', fn (NSEvent $event): bool => $this->mouseMoved($event));
        }

        if ($wants(CanvasEvent::ENTER)) {
            $this->view->on('mouseEntered:', fn (NSEvent $event): bool => $this->pointerEntered(...$this->position($event), modifiers: $this->modifiers($event)));
        }

        if ($wants(CanvasEvent::LEAVE)) {
            $this->view->on('mouseExited:', fn (NSEvent $event): bool => $this->pointerLeft(...$this->position($event), modifiers: $this->modifiers($event)));
        }

        if ($wants(CanvasEvent::SCROLL)) {
            $this->view->on('scrollWheel:', function (NSEvent $event): bool {
                [$dx, $dy, $precise] = $this->scrollDistance($event);
                [$x, $y] = $this->position($event);

                return $this->pointerScrolled($dx, $dy, $precise, $x, $y, $this->modifiers($event));
            });
        }

        if ($wants(CanvasEvent::MOVE, CanvasEvent::ENTER, CanvasEvent::LEAVE)) {
            // AppKit keeps the area to what shows of the view, so the rectangle given here is not read.
            $this->tracking = NSTrackingArea::initWithRectOptionsOwnerUserInfo(
                new NSRect(0, 0, 0, 0),
                NSTrackingAreaOptions::MOUSE_ENTERED_AND_EXITED->value
                    | NSTrackingAreaOptions::MOUSE_MOVED->value
                    | NSTrackingAreaOptions::ACTIVE_IN_KEY_WINDOW->value
                    | NSTrackingAreaOptions::IN_VISIBLE_RECT->value
                    | NSTrackingAreaOptions::ENABLED_DURING_MOUSE_DRAG->value,
                $this->view,
                null,
            );
            $this->view->addTrackingArea($this->tracking);
        }
    }

    private function mouseDown(NSEvent $event): bool
    {
        $button = $this->pointerButton($event);
        [$x, $y] = $this->position($event);

        if (($button === PointerButton::LEFT) && $this->takesFocus() && !$this->hasFocus()) {
            $this->view->window()?->makeFirstResponder($this->view);
        }

        return $this->presses && $button && $this->pointerPressed($button, $x, $y, $event->clickCount(), $this->modifiers($event));
    }

    private function mouseUp(NSEvent $event): bool
    {
        $button = $this->pointerButton($event);
        [$x, $y] = $this->position($event);

        return $button && $this->pointerReleased($button, $x, $y, $this->modifiers($event));
    }

    /**
     * AppKit sends the moves over the whole window to its first responder too, which this view can be: only
     * those over the canvas are the canvas's.
     */
    private function mouseMoved(NSEvent $event): bool
    {
        [$x, $y] = $this->position($event);
        $bounds = $this->view->bounds();
        $over = ($x >= 0.0) && ($y >= 0.0) && ($x < $bounds->width) && ($y < $bounds->height);

        return $over && $this->pointerMoved($x, $y, $this->modifiers($event));
    }

    /**
     * Where an event happened, in points from the view's upper-left corner.
     *
     * @return array{float, float}
     */
    private function position(NSEvent $event): array
    {
        return $this->pointIn($this->view, $event->locationInWindow());
    }

    /**
     * A rectangle given from the canvas's upper-left corner, in the view's coordinates and cut to $within;
     * null when nothing of it is left.
     */
    private function placed(Rect $rect, NSRect $within): ?NSRect
    {
        $bounds = $this->view->bounds();
        $bottom = $bounds->y + $bounds->height - $rect->y - $rect->height;
        $left = max($bounds->x + $rect->x, $within->x);
        $low = max($bottom, $within->y);
        $right = min($bounds->x + $rect->x + $rect->width, $within->x + $within->width);
        $high = min($bottom + $rect->height, $within->y + $within->height);

        return (($right > $left) && ($high > $low)) ? new NSRect($left, $low, $right - $left, $high - $low) : null;
    }

    /**
     * Gives AppKit the cursor rectangles, which it asks for with resetCursorRects and does not cut to what
     * shows of the view. The style's cursor is under them all, and an area under the ones it holds: AppKit
     * takes rectangles that are nested whole.
     */
    private function resetCursors(): bool
    {
        $visible = $this->view->visibleRect();
        $areas = $this->cursors();
        usort($areas, static fn (CanvasCursor $one, CanvasCursor $other): int => ($other->rect->width * $other->rect->height) <=> ($one->rect->width * $one->rect->height));

        if (!is_null($this->style()->cursor) && ($visible->width > 0.0) && ($visible->height > 0.0)) {
            $this->view->addCursorRectCursor($visible, $this->api()->nativeCursor($this->style()->cursor));
        }

        foreach ($areas as $area) {
            $rect = $this->placed($area->rect, $visible);

            if (!is_null($rect)) {
                $this->view->addCursorRectCursor($rect, $this->api()->nativeCursor($area->cursor));
            }
        }

        return true;
    }

    private function api(): AppkitToolkitAPI
    {
        return $this->kit->api();
    }

    /**
     * The view hands on keys while anything they give is listened for: with no handler they go up the
     * responder chain, as from any view.
     */
    private function listenToKeys(bool $listen): void
    {
        $this->forgetKeys();

        if ($listen) {
            $this->view->on('keyDown:', fn (NSEvent $event): bool => $this->keyDown($event));
            $this->view->on('keyUp:', fn (NSEvent $event): bool => $this->keyUp($event));
            $this->view->on('flagsChanged:', fn (NSEvent $event): bool => $this->flagsChanged($event));
            $this->view->on('insertText:replacementRange:', function (string $text): bool {
                $this->textCommitted($text);

                return true;
            });
            $this->view->on('doCommandBySelector:', function (string $selector): bool {
                $this->command($selector);

                return true;
            });
            $this->releases = NSEvent::addLocalMonitorForEventsMatchingMaskHandler(NSEventMask::KEY_UP, function (NSEvent $event): NSEvent {
                $command = ($event->modifierFlags() & NSEventModifierFlags::COMMAND->value) != 0;

                if ($command && $this->focused() && ($event->windowNumber() === $this->view->window()?->windowNumber())) {
                    $this->keyUp($event);
                }

                return $event;
            });
        }
    }

    /**
     * Every key is taken, so AppKit does not beep for one that gives nothing. The key is posted before what
     * AppKit makes of it. A canvas that wants only keys has AppKit translate Tab alone, which is how the
     * focus moves on: any other key would start an input method composing text nobody wants.
     */
    private function keyDown(NSEvent $event): bool
    {
        $key = Key::fromDarwin($event->keyCode());

        if ($key) {
            $this->keyPressed($key, $this->modifiers($event), $event->isARepeat());
        }

        if (($key == Key::TAB) || $this->listensFor(CanvasEvent::TEXT) || $this->listensFor(CanvasEvent::COMMAND)) {
            $this->view->interpretKeyEvents([$event]);
        }

        return true;
    }

    private function keyUp(NSEvent $event): bool
    {
        $key = Key::fromDarwin($event->keyCode());

        return $key && $this->keyReleased($key, $this->modifiers($event));
    }

    private function flagsChanged(NSEvent $event): bool
    {
        $key = Key::fromDarwin($event->keyCode());
        $taken = false;

        foreach ($this->modifierSteps($event, $key, $key && $this->holdsKey($key)) as $down) {
            $taken = $down
                ? $this->keyPressed($key, $this->modifiers($event), false)
                : $this->keyReleased($key, $this->modifiers($event));
        }

        return $taken;
    }

    /**
     * A command AppKit made of a key. Tab and Shift-Tab move the focus on unless the canvas takes them, and
     * the commands that only ever move the focus always do.
     */
    private function command(string $selector): void
    {
        $quote = EditingCommands::quote($selector);
        $command = EditingCommands::from($selector);

        match (true) {
            $selector === 'selectNextKeyView:', ($selector === 'insertTab:') && !$this->takesTab() => $this->view->window()?->selectNextKeyView(null),
            $selector === 'selectPreviousKeyView:', ($selector === 'insertBacktab:') && !$this->takesTab() => $this->view->window()?->selectPreviousKeyView(null),
            !is_null($quote) => $this->textCommitted($quote),
            !is_null($command) => $this->textCommanded(...$command),
            default => null,
        };
    }

    /**
     * AppKit tells the canvases of a window in no order it promises, so the one that has the focus now sees
     * to it that the one that had it says so first.
     */
    private function responderChanged(): void
    {
        $focused = $this->hasFocus();

        if ($focused) {
            self::$holders ??= new WeakMap();
            $before = (self::$holders[$this->kit] ?? null)?->get();
            self::$holders[$this->kit] = WeakReference::create($this);

            if ($before !== $this) {
                $before?->focusChanged(false);
            }
        }

        $this->focusChanged($focused);
    }

    private function hasFocus(): bool
    {
        return $this->view->window()?->firstResponder()?->isEqual($this->view) ?? false;
    }

    private function forgetResponder(): void
    {
        if (!is_null($this->responder) && !is_null($this->watched)) {
            $this->responder->stop($this->watched, 'firstResponder', 0);
        }

        [$this->responder, $this->watched] = [null, null];
    }

    private function forgetKeys(): void
    {
        foreach (['keyDown:', 'keyUp:', 'flagsChanged:', 'insertText:replacementRange:', 'doCommandBySelector:'] as $selector) {
            $this->view->off($selector);
        }

        if (!is_null($this->releases)) {
            NSEvent::removeMonitor($this->releases);
            $this->releases = null;
        }
    }

    private function forgetPointer(): void
    {
        foreach ([
            'mouseDown:', 'mouseDragged:', 'mouseUp:',
            'rightMouseDown:', 'rightMouseDragged:', 'rightMouseUp:',
            'otherMouseDown:', 'otherMouseDragged:', 'otherMouseUp:',
            'mouseMoved:', 'mouseEntered:', 'mouseExited:', 'scrollWheel:',
        ] as $selector) {
            $this->view->off($selector);
        }

        if (!is_null($this->tracking)) {
            $this->view->removeTrackingArea($this->tracking);
            $this->tracking = null;
        }
    }

    private function forgetTooltips(): void
    {
        foreach ($this->shown as $tooltip) {
            $this->view->removeToolTip($tooltip['tag']);
        }

        $this->shown = [];
    }

    /**
     * The view's handlers hold the canvas and the canvas holds the view, so they are taken off here.
     */
    protected function destroyNative(): void
    {
        $this->forgetPointer();
        $this->forgetTooltips();
        $this->view->off('resetCursorRects');
        $this->api()->leaveCursorTo($this->uuid(), null);
        $this->forgetResponder();
        $this->forgetKeys();
        $this->applyFocus(false);
        $this->view->off('acceptsFirstResponder');
        $this->pixels->release($this->view->layer());
        $this->view->removeFromSuperview();
    }
}
