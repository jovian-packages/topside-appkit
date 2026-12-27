<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\Views\CanvasLeft;
use Surface\Contracts\Toolkits\Mail\Views\CanvasMoved;
use Surface\Contracts\Toolkits\Mail\Views\CanvasEntered;
use Surface\Contracts\Toolkits\Mail\Views\CanvasPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasReleased;
use Surface\Contracts\Toolkits\Mail\Views\CanvasScrolled;
use Jovian\UIToolkits\Appkit\UI\AppkitCanvas;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file: this test opens it and asserts everything on it. The person's own
 * pointer may be over it, and is heard only while the bridge turns: what was posted is thrown away after
 * each turn, and nothing turns between an event sent and what is read of it.
 */

/**
 * A point of a canvas, from its upper-left corner, in the base coordinates of its window.
 */
function pointerSpot(NSView $view, float $x, float $y): NSPoint
{
    $rect = $view->convertRectToView($view->bounds(), null);

    return new NSPoint($rect->x + $x, $rect->y + $rect->height - $y);
}

/**
 * A mouse event at a point of a canvas, as AppKit makes one for a person's mouse.
 */
function pointerEvent(NSEventType $type, NSView $view, float $x, float $y, int $clicks = 1, int $flags = 0): NSEvent
{
    return NSEvent::mouseEventWithTypeLocationModifierFlagsTimestampWindowNumberContextEventNumberClickCountPressure(
        $type, pointerSpot($view, $x, $y), $flags, 0.0, $view->window()->windowNumber(), null, 0, $clicks, 1.0,
    );
}

it('hands a canvas its pointer, and AppKit the cursors and tooltips of its rectangles', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    };
    $app->registerInstance('log', $log);

    $windowBridge = new AppkitWindowBridge($app);
    $windowBridge->bringOnline();
    $toolkitBridge = new AppkitToolkitBridge($app);

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit canvas pointer', width: 480, height: 240)))->toBeTrue();
        $native = $window->nativeWindow();

        // Two canvases side by side, so the one looked at is narrower than the window's content.
        $row = $toolkitBridge->kit($window)->column('root')->row('pair');
        $fill = Style::empty()->withFill(Fill::BOTH)->withMinSize(new Size(120, 120));
        $row->setStyle($fill->withCursor(Cursor::POINTER));

        /** @var AppkitCanvas $canvas */
        $canvas = $row->canvas('stage', new PixelSurface());
        /** @var AppkitCanvas $side */
        $side = $row->canvas('side', new PixelSurface());
        $canvas->setStyle($fill->withTooltip('The whole canvas'));
        $side->setStyle($fill);

        // A click in a window that is not key only brings it forward.
        for ($tries = 0; $tries < 150 && !($canvas->drawable() && $side->drawable() && $native->isKeyWindow()); $tries++) {
            $windowBridge->commit(0.02);
        }

        $view = $canvas->native();
        $width = $view->bounds()->width;
        $drain = fn (): array => array_values(array_filter(
            $toolkitBridge->mailbox()->drain(),
            static fn (object $mail): bool => $mail instanceof PrimitiveMail,
        ));
        $send = static fn (NSEvent $event) => NSApplication::sharedApplication()->sendEvent($event);
        $of = ['main', 'root.pair.stage', $canvas->uuid()];
        $none = new Modifiers();
        $drain();

        expect($native->isKeyWindow())->toBeTrue(implode(' ', $log->records))
            ->and($width)->toBeLessThan(400.0);

        // It posts nothing until it listens.
        $send(pointerEvent(NSEventType::LEFT_MOUSE_DOWN, $view, 10.0, 10.0));
        $send(pointerEvent(NSEventType::LEFT_MOUSE_UP, $view, 10.0, 10.0));
        $view->mouseMoved(pointerEvent(NSEventType::MOUSE_MOVED, $view, 12.0, 10.0));

        expect($drain())->toBe([]);

        $canvas->listen(CanvasEvent::PRESS, CanvasEvent::RELEASE, CanvasEvent::MOVE, CanvasEvent::ENTER, CanvasEvent::LEAVE, CanvasEvent::SCROLL);

        // Three clicks in a row, the last with Shift, from the canvas's upper-left corner.
        foreach ([1 => 0, 2 => 0, 3 => NSEventModifierFlags::SHIFT->value] as $clicks => $flags) {
            $send(pointerEvent(NSEventType::LEFT_MOUSE_DOWN, $view, 10.5, 20.0, $clicks, $flags));
            $send(pointerEvent(NSEventType::LEFT_MOUSE_UP, $view, 10.5, 20.0, $clicks, $flags));
        }

        $shift = new Modifiers(shift: true);
        expect($drain())->toEqual([
            new CanvasPressed(...[...$of, 10.5, 20.0, PointerButton::LEFT, 1, $none]),
            new CanvasReleased(...[...$of, 10.5, 20.0, PointerButton::LEFT, 1, $none]),
            new CanvasPressed(...[...$of, 10.5, 20.0, PointerButton::LEFT, 2, $none]),
            new CanvasReleased(...[...$of, 10.5, 20.0, PointerButton::LEFT, 2, $none]),
            new CanvasPressed(...[...$of, 10.5, 20.0, PointerButton::LEFT, 3, $shift]),
            new CanvasReleased(...[...$of, 10.5, 20.0, PointerButton::LEFT, 3, $shift]),
        ]);

        // A drag goes over the canvas beside it and out of the window, and its release is still its own,
        // with the click count of its press.
        $send(pointerEvent(NSEventType::LEFT_MOUSE_DOWN, $view, 30.0, 30.0));
        $send(pointerEvent(NSEventType::LEFT_MOUSE_DRAGGED, $view, $width + 25.0, 40.0));
        $over = $drain();
        $send(pointerEvent(NSEventType::LEFT_MOUSE_DRAGGED, $view, -60.0, -90.0));
        $send(pointerEvent(NSEventType::LEFT_MOUSE_UP, $view, -60.0, -90.0, 0));

        expect($over)->toEqual([
            new CanvasPressed(...[...$of, 30.0, 30.0, PointerButton::LEFT, 1, $none]),
            new CanvasMoved(...[...$of, $width + 25.0, 40.0, [PointerButton::LEFT], $none]),
        ])
            ->and($drain())->toEqual([
                new CanvasMoved(...[...$of, -60.0, -90.0, [PointerButton::LEFT], $none]),
                new CanvasReleased(...[...$of, -60.0, -90.0, PointerButton::LEFT, 1, $none]),
            ]);

        $send(pointerEvent(NSEventType::RIGHT_MOUSE_DOWN, $view, 5.0, 6.0));
        $send(pointerEvent(NSEventType::RIGHT_MOUSE_UP, $view, 5.0, 6.0));

        expect($drain())->toEqual([
            new CanvasPressed(...[...$of, 5.0, 6.0, PointerButton::RIGHT, 1, $none]),
            new CanvasReleased(...[...$of, 5.0, 6.0, PointerButton::RIGHT, 1, $none]),
        ]);

        // AppKit routes these for a real pointer only, so the view is sent the messages themselves. A move
        // off the canvas, which a first responder is sent too, is not the canvas's.
        $view->mouseEntered(pointerEvent(NSEventType::MOUSE_MOVED, $view, 0.5, 7.0));
        $view->mouseMoved(pointerEvent(NSEventType::MOUSE_MOVED, $view, 8.0, 7.0));
        $view->mouseMoved(pointerEvent(NSEventType::MOUSE_MOVED, $view, $width + 3.0, 7.0));
        $view->mouseExited(pointerEvent(NSEventType::MOUSE_MOVED, $view, $width + 4.0, 7.0));

        expect($drain())->toEqual([
            new CanvasEntered(...[...$of, 0.5, 7.0, $none]),
            new CanvasMoved(...[...$of, 8.0, 7.0, [], $none]),
            new CanvasLeft(...[...$of, $width + 4.0, 7.0, $none]),
        ]);

        // One wheel scrolls lines and a touchpad points; across is turned over, down is as AppKit has it.
        $lines = NSEvent::eventWithCGEvent(CGEvent::createScrollWheelEvent2(null, CGScrollEventUnit::LINE, 2, 3, 2, 0));
        $points = NSEvent::eventWithCGEvent(CGEvent::createScrollWheelEvent2(null, CGScrollEventUnit::PIXEL, 2, -14, 5, 0));
        $view->scrollWheel($lines);
        $view->scrollWheel($points);
        $scrolled = $drain();

        expect($scrolled)->toHaveCount(2)
            ->and($scrolled[0])->toBeInstanceOf(CanvasScrolled::class)
            ->and([$scrolled[0]->dx, $scrolled[0]->dy, $scrolled[0]->precise])->toEqual([-$lines->scrollingDeltaX(), $lines->scrollingDeltaY(), false])
            ->and($scrolled[0]->dy)->toBeGreaterThan(0.0)
            ->and($scrolled[0]->dx)->toBeLessThan(0.0)
            ->and([$scrolled[1]->dx, $scrolled[1]->dy, $scrolled[1]->precise])->toEqual([-$points->scrollingDeltaX(), $points->scrollingDeltaY(), true])
            ->and($scrolled[1]->dy)->toBeLessThan(0.0);

        // A canvas with a cursor of its own is left to it; one without shows the cursor of what holds it.
        $api = $toolkitBridge->api();
        $content = $native->contentView();
        $cursorAt = static fn (AppkitCanvas $at): Cursor => $api->cursorOver($content, pointerSpot($at->native(), 40.0, 40.0));

        expect($cursorAt($canvas))->toBe(Cursor::POINTER);

        $canvas->setCursors([
            new CanvasCursor(new Rect(0.0, 0.0, 60.0, 60.0), Cursor::TEXT),
            new CanvasCursor(new Rect(10.0, 10.0, 5.0, 40.0), Cursor::RESIZE_HORIZONTAL),
            new CanvasCursor(new Rect(5000.0, 0.0, 10.0, 10.0), Cursor::NOT_ALLOWED),
        ]);

        expect($cursorAt($canvas))->toBe(Cursor::DEFAULT)
            ->and($cursorAt($side))->toBe(Cursor::POINTER);

        $canvas->setCursors([]);

        expect($cursorAt($canvas))->toBe(Cursor::POINTER);

        $canvas->setStyle($canvas->style()->withCursor(Cursor::NOT_ALLOWED));

        expect($cursorAt($canvas))->toBe(Cursor::DEFAULT);

        // The style's tooltip gives way to those of rectangles, and comes back. One off the canvas is kept
        // by the canvas and not given to AppKit.
        $given = fn (): array => (fn (): array => array_column($this->shown, 'tag'))->call($canvas);

        expect($view->toolTip())->toBe('The whole canvas');

        $canvas->setTooltips([
            new CanvasTooltip(new Rect(0.0, 0.0, 50.0, 20.0), 'First'),
            new CanvasTooltip(new Rect(0.0, 20.0, 50.0, 20.0), 'Second'),
            new CanvasTooltip(new Rect(0.0, 5000.0, 50.0, 20.0), 'Out of sight'),
        ]);
        $first = $given();

        expect($first)->toHaveCount(2)
            ->and($first)->not->toContain(0)
            ->and($first[0])->not->toBe($first[1])
            ->and($view->toolTip())->toBeNull();

        $canvas->setTooltips([new CanvasTooltip(new Rect(0.0, 5.0, 50.0, 20.0), 'Moved')]);

        expect($given())->toHaveCount(1);

        // In a window that grew, the canvas still counts from its upper-left corner.
        $tall = $view->bounds()->height;
        $native->setContentSize(new NSSize(640.0, 380.0));

        for ($tries = 0; $tries < 60 && $view->bounds()->height == $tall; $tries++) {
            $windowBridge->commit(0.02);
        }

        $windowBridge->commit(0.02);
        $drain();
        $send(pointerEvent(NSEventType::LEFT_MOUSE_DOWN, $view, 10.5, 20.0));

        expect($view->bounds()->height)->toBeGreaterThan($tall)
            ->and($drain())->toEqual([new CanvasPressed(...[...$of, 10.5, 20.0, PointerButton::LEFT, 1, $none])])
            ->and($given())->toHaveCount(1);

        $canvas->setTooltips([]);

        expect($given())->toBe([])
            ->and($view->toolTip())->toBe('The whole canvas');

        // Removed in the middle of a drag, it lets go of everything.
        $release = pointerEvent(NSEventType::LEFT_MOUSE_UP, $view, 10.5, 20.0);
        $moved = pointerEvent(NSEventType::MOUSE_MOVED, $view, 11.0, 21.0);
        $canvas->setTooltips([new CanvasTooltip(new Rect(0.0, 0.0, 50.0, 20.0), 'Last')]);
        $canvas->remove();
        $send($release);
        $view->mouseMoved($moved);
        $view->scrollWheel($points);

        expect($drain())->toBe([])
            ->and($given())->toBe([])
            ->and($log->records)->toBe([]);
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
