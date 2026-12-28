<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Mail\Views\ScrollBarMoved;
use Surface\Contracts\Toolkits\Mail\Views\ScrollViewMoved;
use Jovian\UIToolkits\Appkit\UI\AppkitScrollBar;
use Jovian\UIToolkits\Appkit\UI\AppkitScrollView;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file: this test opens it and asserts everything on it.
 */

/**
 * Puts a mouse event for the left button, at a point in a view's own coordinates, in the application's queue.
 * A scroller that is pressed takes the moves and the release from there itself.
 */
function scrollMouse(NSView $view, NSEventType $type, float $x, float $y): void
{
    $at = $view->convertRectToView(new NSRect($x, $y, 0.0, 0.0), null);
    NSApplication::sharedApplication()->postEventAtStart(NSEvent::mouseEventWithTypeLocationModifierFlagsTimestampWindowNumberContextEventNumberClickCountPressure(
        $type, new NSPoint($at->x, $at->y), 0, 0.0, $view->window()->windowNumber(), null, 0, 1, 1.0,
    ), false);
}

it('drags, pages and disables a scroll bar, and scrolls a scroll view from code without mail', function () {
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
        expect($window->open(new WindowOptions(title: 'AppKit scrolling', width: 520, height: 320)))->toBeTrue();
        $native = $window->nativeWindow();

        $fill = Style::empty()->withFill(Fill::BOTH)->withMinSize(new Size(120, 120));
        $root = $toolkitBridge->kit($window)->column('root');
        $row = $root->row('pair')->setStyle($fill);
        /** @var AppkitScrollView $left */
        $left = $row->scrollView('left')->setStyle($fill);
        /** @var AppkitScrollView $right */
        $right = $row->scrollView('right')->setStyle($fill);
        /** @var AppkitScrollBar $bar */
        $bar = $row->scrollBar('bar', false, 90.0, 10.0, 0.0);
        /** @var AppkitScrollBar $across */
        $across = $root->scrollBar('across', true, 30.0, 10.0, 15.0);

        foreach (range(1, 40) as $line) {
            $left->label("line{$line}", "Line {$line}");
            $right->label("line{$line}", "Line {$line}");
        }

        // Asked for in the turn the content is built, before any of it is laid out.
        $right->scrollTo(0, 60);

        $turn = function () use ($windowBridge): void {
            for ($passes = 0; $passes < 5; $passes++) {
                $windowBridge->commit(0.02);
            }
        };

        // A click in a window that is not key only brings it forward.
        for ($tries = 0; $tries < 150 && !$native->isKeyWindow(); $tries++) {
            $windowBridge->commit(0.02);
        }
        $turn();
        $drain = fn (): array => array_values(array_filter(
            $toolkitBridge->mailbox()->drain(),
            static fn (object $mail): bool => ($mail instanceof ScrollBarMoved) || ($mail instanceof ScrollViewMoved),
        ));

        expect($native->isKeyWindow())->toBeTrue(implode(' ', $log->records))
            ->and($right->offset())->toBe([0, 60])
            ->and($right->native()->contentView()->bounds()->y)->toEqualWithDelta(60.0, 0.5)
            ->and($left->offset())->toBe([0, 0]);
        $drain();

        // Each bar runs its own way, as thick as AppKit makes one that is always on show.
        $scroller = $bar->native();
        $thickness = NSScroller::scrollerWidthForControlSizeScrollerStyle(NSControlSize::REGULAR, NSScrollerStyle::LEGACY);

        // A scroll view shows a bar only while there is something to scroll to along it.
        expect($left->native()->autohidesScrollers())->toBeTrue()
            ->and($right->native()->autohidesScrollers())->toBeTrue();

        expect($scroller->scrollerStyle())->toBe(NSScrollerStyle::LEGACY)
            ->and($scroller->bounds()->width)->toBe($thickness)
            ->and($scroller->bounds()->height)->toBeGreaterThan(100.0)
            ->and($across->native()->bounds()->height)->toBe($thickness)
            ->and($across->native()->bounds()->width)->toBeGreaterThan(400.0)
            ->and($scroller->isEnabled())->toBeTrue()
            ->and($scroller->doubleValue())->toBe(0.0)
            ->and($scroller->knobProportion())->toEqualWithDelta(0.1, 0.0001)
            ->and($across->native()->doubleValue())->toBe(0.5)
            ->and($across->native()->knobProportion())->toEqualWithDelta(0.25, 0.0001);

        // The knob is dragged down in three moves. Each is heard while the button is down; what waits is the last.
        // AppKit makes one move of several that wait together, so each is sent once the one before was heard.
        $knob = $scroller->rectForPart(NSScrollerPart::KNOB);
        $x = $knob->x + $knob->width / 2;
        $y = $knob->y + $knob->height / 2;
        $next = [
            fn () => scrollMouse($scroller, NSEventType::LEFT_MOUSE_DRAGGED, $x, $y + 40.0),
            fn () => scrollMouse($scroller, NSEventType::LEFT_MOUSE_DRAGGED, $x, $y + 60.0),
            fn () => scrollMouse($scroller, NSEventType::LEFT_MOUSE_UP, $x, $y + 60.0),
        ];
        $hits = [];
        $target = $scroller->target();
        $watch = new ObjCTarget(function () use ($scroller, $target, $bar, &$hits, &$next): void {
            $scroller->sendActionTo(ObjCTarget::ACTION, $target);
            $hits[] = [$scroller->hitPart(), $bar->value()];

            if (($scroller->hitPart() === NSScrollerPart::KNOB) && ($bar->value() > 0.0) && $next !== []) {
                array_shift($next)();
            }
        });
        $scroller->setTarget($watch);

        // Lets go of the button if the scroller never says it moved, so the test fails and does not wait for ever.
        $release = new ObjCTarget(fn () => scrollMouse($scroller, NSEventType::LEFT_MOUSE_UP, $x, $y));
        $guard = NSTimer::timerWithTimeIntervalTargetSelectorUserInfoRepeats(3.0, $release, ObjCTarget::ACTION, null, true);
        NSRunLoop::mainRunLoop()->addTimerForMode($guard, NSEventTrackingRunLoopMode);

        scrollMouse($scroller, NSEventType::LEFT_MOUSE_DOWN, $x, $y);
        scrollMouse($scroller, NSEventType::LEFT_MOUSE_DRAGGED, $x, $y + 20.0);
        $turn();
        $guard->invalidate();

        $dragged = array_column(array_filter($hits, static fn (array $hit): bool => $hit[0] === NSScrollerPart::KNOB), 1);
        expect($bar->value())->toBeGreaterThan(5.0)
            ->and($bar->value())->toBeLessThan(90.0)
            ->and($scroller->doubleValue() * 90.0)->toEqualWithDelta($bar->value(), 0.001)
            ->and($next)->toBe([])
            ->and(count(array_unique($dragged)))->toBe(3)
            ->and($drain())->toEqual([new ScrollBarMoved('main', 'root.pair.bar', $bar->uuid(), $bar->value())]);

        // A click in the track under the knob pages, or jumps there, as the person has set it.
        $hits = [];
        $before = $bar->value();
        $slot = $scroller->rectForPart(NSScrollerPart::KNOB_SLOT);
        scrollMouse($scroller, NSEventType::LEFT_MOUSE_DOWN, $x, $slot->y + $slot->height - 4.0);
        scrollMouse($scroller, NSEventType::LEFT_MOUSE_UP, $x, $slot->y + $slot->height - 4.0);
        $turn();

        $pages = count(array_filter($hits, static fn (array $hit): bool => $hit[0] === NSScrollerPart::INCREMENT_PAGE));
        expect($hits)->not->toBe([])
            ->and($bar->value())->toBeGreaterThan($before)
            ->and($scroller->doubleValue() * 90.0)->toEqualWithDelta($bar->value(), 0.001)
            ->and($drain())->toEqual([new ScrollBarMoved('main', 'root.pair.bar', $bar->uuid(), $bar->value())]);

        if ($pages > 0) {
            expect($bar->value())->toEqualWithDelta(min(90.0, $before + $pages * 10.0), 0.001);
        }
        $scroller->setTarget($target);

        // What PHP sets is on the scroller and in no mail.
        $bar->setValue(45.0);
        expect($scroller->doubleValue())->toBe(0.5);

        $bar->setMaximum(30.0)->setPage(30.0);
        expect($bar->value())->toBe(30.0)
            ->and($scroller->doubleValue())->toBe(1.0)
            ->and($scroller->knobProportion())->toEqualWithDelta(0.5, 0.0001);

        $bar->setMaximum(0.0);
        expect($scroller->isEnabled())->toBeFalse()
            ->and($bar->isEnabled())->toBeTrue();

        $bar->setMaximum(90.0);
        expect($scroller->isEnabled())->toBeTrue()
            ->and($bar->setEnabled(false)->native()->isEnabled())->toBeFalse()
            ->and($drain())->toBe([]);

        // A scroll view goes where it is told, no further than its content, and its bars come along.
        $clip = $left->native()->contentView();
        $left->scrollTo(0, 100);
        expect($left->offset())->toBe([0, 100])
            ->and($clip->bounds()->y)->toEqualWithDelta(100.0, 0.5);

        $left->scrollTo(0, 100000);
        $end = $left->native()->documentView()->frame()->height - $clip->bounds()->height;
        expect($clip->bounds()->y)->toEqualWithDelta($end, 0.5)
            ->and($left->offset()[1])->toBe((int) round($end));
        $turn();
        expect($drain())->toBe([]);

        // Scrolled by anything else it posts, and the view beside it follows without a word.
        $clip->scrollToPoint(new NSPoint(0.0, 80.0));
        $mail = $drain();
        expect($mail)->toHaveCount(1)
            ->and([$mail[0]->path(), $mail[0]->x, $mail[0]->y])->toBe(['root.pair.left', 0, 80]);

        $right->scrollTo($mail[0]->x, $mail[0]->y);
        $turn();
        expect($right->native()->contentView()->bounds()->y)->toEqualWithDelta(80.0, 0.5)
            ->and($right->offset())->toBe($left->offset())
            ->and($drain())->toBe([]);

        // Content added in this turn is reached in it.
        foreach (range(41, 80) as $line) {
            $left->label("line{$line}", "Line {$line}");
        }
        $left->scrollTo(0, (int) $end + 200);
        $turn();
        expect($left->offset())->toBe([0, (int) $end + 200]);

        $bar->remove();
        expect($scroller->target())->toBeNull()
            ->and($scroller->superview())->toBeNull()
            ->and($log->records)->toBe([]);
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
