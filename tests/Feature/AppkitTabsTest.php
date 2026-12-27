<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Toolkits\UI\Tab;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\Alignment;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Mail\Views\TabSelected;
use Surface\Contracts\Toolkits\Mail\Views\TabsReordered;
use Surface\Contracts\Toolkits\Mail\Views\TabCloseRequested;
use Jovian\UIToolkits\Appkit\UI\AppkitTabView;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file: this test opens it and asserts everything on it.
 */

/**
 * A mouse event in the middle of a view, or as far to its side as told, as AppKit makes one for a person's mouse.
 */
function tabEvent(NSEventType $type, NSView $view, float $aside = 0.0): NSEvent
{
    $rect = $view->convertRectToView($view->bounds(), null);

    return NSEvent::mouseEventWithTypeLocationModifierFlagsTimestampWindowNumberContextEventNumberClickCountPressure(
        $type, new NSPoint($rect->x + $rect->width / 2 + $aside, $rect->y + $rect->height / 2), 0, 0.0, $view->window()->windowNumber(), null, 0, 1, 1.0,
    );
}

/**
 * The frame a canvas's layer shows: the length of its rows, the length IOSurface itself gives rows of that
 * width, and the BGRA bytes in its middle. The window server shows a surface only when its rows are aligned.
 *
 * @return array{int, int, string}
 */
function tabFrame(NSView $view): array
{
    $surface = $view->layer()->contents();
    $own = IOSurface::initWithProperties([
        IOSurfacePropertyKeyWidth => $surface->width(),
        IOSurfacePropertyKeyHeight => $surface->height(),
        IOSurfacePropertyKeyBytesPerElement => 4,
        IOSurfacePropertyKeyPixelFormat => unpack('N', 'BGRA')[1],
    ]);
    $middle = intdiv($surface->height(), 2) * $surface->bytesPerRow() + intdiv($surface->width(), 2) * 4;
    $surface->lockWithOptionsSeed(kIOSurfaceLockReadOnly, 0);
    CFData::create(null, $surface->baseAddress() + $middle, 4)->getBytes(new CFRange(0, 4), $bytes);
    $surface->unlockWithOptionsSeed(kIOSurfaceLockReadOnly, 0);

    return [$surface->bytesPerRow(), $own->bytesPerRow(), bin2hex($bytes)];
}

it('opens, closes, marks, selects and drags tabs over pages that stay as they are', function () {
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
    $pixels = null;

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit tabs', width: 600, height: 300)))->toBeTrue();
        $native = $window->nativeWindow();

        $root = $toolkitBridge->kit($window)->column('root');
        /** @var AppkitTabView $tabs */
        $tabs = $root->tabView('tabs', managed: true);
        $under = $root->label('under', 'A line under the pages');
        $tabs->setStyle(Style::empty()->withFill(Fill::BOTH)->withMinSize(new Size(200, 120)));
        $tabs->setClosable(true)->setReorderable(true);
        $long = 'A title much too long for the tab it is on, which is cut at its end';
        $a = $tabs->insertTab(0, 'a', new Tab('a.php', 'First'));
        $b = $tabs->insertTab(1, 'b', new Tab('b.php', $long));
        $c = $tabs->insertTab(2, 'c', new Tab('c.php', 'Pinned', closable: false));
        $field = $a->textInput('field');
        $canvas = $a->canvas('stage', $surface = new PixelSurface());
        // As wide as leaves its rows unaligned at one pixel to the point and at two.
        $canvas->setStyle(Style::empty()->withAlign(Alignment::parse('start'))->withMinSize(new Size(333, 90))->withMaxSize(new Size(333, 90)));

        // A click in a window that is not key only brings it forward.
        for ($tries = 0; $tries < 150 && !($canvas->drawable() && $native->isKeyWindow()); $tries++) {
            $windowBridge->commit(0.02);
        }
        expect($native->isKeyWindow())->toBeTrue(implode(' ', $log->records));

        $bar = $tabs->bar();
        $clip = $bar->native()->contentView();
        $settle = function (int $turns = 3) use ($windowBridge): void {
            for ($turn = 0; $turn < $turns; $turn++) {
                $windowBridge->commit(0.02);
            }
        };
        $send = static fn (NSEvent $event) => NSApplication::sharedApplication()->sendEvent($event);
        $mail = static fn (): array => array_values(array_filter(
            $toolkitBridge->mailbox()->drain(),
            static fn (object $piece): bool => $piece instanceof TabSelected || $piece instanceof TabCloseRequested || $piece instanceof TabsReordered,
        ));
        $frames = static fn (): array => array_map(static fn (string $name): NSRect => $bar->tab($name)->view->frame(), $bar->order());
        $of = ['main', 'root.tabs', $tabs->uuid()];
        $settle();

        // The page fills what the bar leaves, and nothing was posted for what PHP did.
        $whole = $tabs->native()->bounds();
        $page = $a->native()->bounds();
        expect($mail())->toBe([])
            ->and($tabs->pages()->selectedTabViewItem()->identifier())->toBe('a')
            ->and($bar->native()->bounds()->height)->toBe(34.0)
            ->and([$whole->width, $whole->height + $under->native()->frame()->height])->toBe([600.0, 300.0])
            ->and([$page->width, $page->height])->toBe([$whole->width, $whole->height - 34.0])
            ->and(array_map(static fn (NSRect $frame): float => $frame->width, $frames()))->toBe([180.0, 180.0, 180.0]);

        // The title that is cut is whole in the tooltip, and only what can be closed has a close button.
        expect($bar->tab('b')->label->frame()->width)->toBeLessThan(180.0)
            ->and($bar->tab('b')->view->toolTip())->toBe($long)
            ->and($bar->tab('a')->button->isHidden())->toBeFalse()
            ->and($bar->tab('c')->button->isHidden())->toBeTrue();

        // What a page holds, to be looked for again after everything that happens around it.
        $field->native()->setStringValue('Typed here');
        $view = $a->native();
        $holder = $view->superview();
        $generation = $surface->generation();
        $input = $field->native();

        // The canvas's frame is on its layer in rows the window server shows.
        $geometry = $surface->geometry();
        $pixels = posi_mem_alloc($geometry->width * 4 * $geometry->height);
        posi_mem_write($pixels, str_repeat(pack('V', 0xFFFF0000), $geometry->width * $geometry->height), 0);
        expect($canvas->output(new PixelMemory($pixels, $geometry->width * 4)))->toBeTrue();
        [$row, $own, $middle] = tabFrame($canvas->native());
        expect($geometry->width)->toBe((int) (333 * $geometry->scale))
            ->and($row)->toBe($own)->toBeGreaterThan($geometry->width * 4)
            ->and($middle)->toBe('0000ffff');

        // The mark, shown and cleared.
        expect($bar->tab('a')->mark->isHidden())->toBeTrue();
        $tabs->setTab($a, new Tab('a.php', 'First', changed: true));
        expect($bar->tab('a')->mark->isHidden())->toBeFalse();
        $settle();
        $title = $bar->tab('a')->label->frame();
        expect($bar->tab('a')->mark->frame()->x)->toBeGreaterThanOrEqual($title->x + $title->width);
        $tabs->setTab($a, new Tab('a.php', 'Renamed'));
        expect($bar->tab('a')->mark->isHidden())->toBeTrue()
            ->and($bar->tab('a')->label->stringValue())->toBe('Renamed');

        // Opened before it and closed again: the page on show is never taken out of the window.
        $new = $tabs->insertTab(0, 'n', new Tab('n.php', 'New'));
        $settle();
        expect($bar->order())->toBe(['n', 'a', 'b', 'c'])
            ->and($tabs->selected())->toBe(1)
            ->and($view->window())->not->toBeNull();
        $tabs->removeTab(0);
        $settle();
        expect($new->isRemoved())->toBeTrue()
            ->and($bar->order())->toBe(['a', 'b', 'c'])
            ->and($tabs->pages()->numberOfTabViewItems())->toBe(3)
            ->and($tabs->selected())->toBe(0)
            ->and($mail())->toBe([]);

        // The close button asks, and removes nothing. AppKit reads its release from the queue as it tracks it.
        NSApplication::sharedApplication()->postEventAtStart(tabEvent(NSEventType::LEFT_MOUSE_UP, $bar->tab('b')->button), true);
        $send(tabEvent(NSEventType::LEFT_MOUSE_DOWN, $bar->tab('b')->button));
        expect($mail())->toEqual([new TabCloseRequested(...[...$of, 'b.php'])])
            ->and($bar->order())->toBe(['a', 'b', 'c'])
            ->and($tabs->selected())->toBe(0);

        // A click on the title, not quite steady, selects and moves nothing. The keyboard stays out of the bar.
        $send(tabEvent(NSEventType::LEFT_MOUSE_DOWN, $bar->tab('b')->label));
        $send(tabEvent(NSEventType::LEFT_MOUSE_DRAGGED, $bar->tab('b')->label, 2.0));
        $send(tabEvent(NSEventType::LEFT_MOUSE_UP, $bar->tab('b')->label, 2.0));
        expect($mail())->toEqual([new TabSelected(...[...$of, 1, 'b.php'])])
            ->and($tabs->pages()->selectedTabViewItem()->identifier())->toBe('b')
            ->and($bar->tab('b')->view->acceptsFirstResponder())->toBeFalse()
            ->and($bar->tab('b')->button->refusesFirstResponder())->toBeTrue()
            ->and($view->window())->toBeNull();
        $settle();

        // Dragged two places along: the bar follows before the release, which moves the tab and posts the order.
        $start = $bar->tab('a')->view;
        $send(tabEvent(NSEventType::LEFT_MOUSE_DOWN, $start));
        $press = tabEvent(NSEventType::LEFT_MOUSE_DRAGGED, $bar->tab('c')->view);
        $release = tabEvent(NSEventType::LEFT_MOUSE_UP, $bar->tab('c')->view);
        $send(tabEvent(NSEventType::LEFT_MOUSE_DRAGGED, $bar->tab('b')->view));
        expect($bar->order())->toBe(['b', 'a', 'c']);
        $send($press);
        expect($bar->order())->toBe(['b', 'c', 'a'])
            ->and($tabs->children())->toBe([$a, $b, $c])
            ->and($start->alphaValue())->toEqualWithDelta(0.6, 0.01);
        $send($release);
        expect($mail())->toEqual([
            new TabSelected(...[...$of, 0, 'a.php']),
            new TabsReordered(...[...$of, ['b.php', 'c.php', 'a.php']]),
        ])
            ->and($tabs->children())->toBe([$b, $c, $a])
            ->and($tabs->selected())->toBe(2)
            ->and($start->alphaValue())->toBe(1.0);
        $settle();
        $places = array_map(static fn (NSRect $frame): float => $frame->x, $frames());
        expect($places)->toBe([4.0, 188.0, 372.0]);

        // A tab closed during a drag ends it: the order is the pages' again, and nothing is posted.
        $drag = tabEvent(NSEventType::LEFT_MOUSE_DRAGGED, $bar->tab('b')->view);
        $drop = tabEvent(NSEventType::LEFT_MOUSE_UP, $bar->tab('b')->view);
        $send(tabEvent(NSEventType::LEFT_MOUSE_DOWN, $start));
        $send($drag);
        expect($bar->order())->toBe(['a', 'b', 'c']);
        $c->remove();
        $send($drag);
        $send($drop);
        expect($mail())->toBe([])
            ->and($bar->order())->toBe(['b', 'a']);

        // Through all of it the page is the very same, with its text and its surface.
        $settle();
        expect($a->native())->toBe($view)
            ->and($view->superview()->isEqual($holder))->toBeTrue()
            ->and($field->native())->toBe($input)
            ->and($input->stringValue())->toBe('Typed here')
            ->and($view->window())->not->toBeNull()
            ->and($canvas->drawable())->toBeTrue()
            ->and($surface->generation())->toBe($generation)
            ->and(tabFrame($canvas->native()))->toBe([$own, $own, '0000ffff']);

        // More tabs than fit: each at its least width, the last one selected and in sight.
        foreach (range(1, 12) as $i) {
            $tabs->insertTab(100, "more-{$i}", new Tab("more-{$i}", "Number {$i}"));
        }
        $tabs->setSelected(13);
        $settle();
        $inSight = static function (string $name) use ($bar, $clip): bool {
            [$tab, $seen] = [$bar->tab($name)->view->frame(), $clip->bounds()];

            return ($tab->x >= $seen->x) && ($tab->x + $tab->width <= $seen->x + $seen->width);
        };
        expect($native->frame()->width)->toBe(600.0)
            ->and($bar->tab('more-1')->view->frame()->width)->toBe(96.0)
            ->and($inSight('more-12'))->toBeTrue()
            ->and($inSight('b'))->toBeFalse();

        // A wheel over the bar brings back the first, and a drag past the edge scrolls along.
        $wheel = NSEvent::eventWithCGEvent(CGEvent::createScrollWheelEvent2(null, CGScrollEventUnit::PIXEL, 1, 5000, 0, 0));
        $bar->tab('more-12')->view->scrollWheel($wheel);
        expect($clip->bounds()->x)->toBe(0.0)
            ->and($inSight('b'))->toBeTrue();
        $tabs->setSelected(0);
        $settle();
        $mail();
        $send(tabEvent(NSEventType::LEFT_MOUSE_DOWN, $bar->tab('b')->view));
        $send(tabEvent(NSEventType::LEFT_MOUSE_DRAGGED, $bar->native(), 340.0));
        $between = $clip->bounds()->x;
        $send(tabEvent(NSEventType::LEFT_MOUSE_DRAGGED, $bar->native(), 340.0));
        expect($between)->toBeGreaterThan(0.0)
            ->and($clip->bounds()->x)->toBeGreaterThan($between)
            ->and($inSight('b'))->toBeTrue();
        $send(tabEvent(NSEventType::LEFT_MOUSE_UP, $bar->native(), 340.0));
        [$order] = $mail();
        expect($order)->toBeInstanceOf(TabsReordered::class)
            ->and(array_search('b.php', $order->keys, true))->toBe(array_search('b', $bar->order(), true))->toBeGreaterThan(5);

        // Most closed again: the bar is at its start.
        while (count($tabs->tabs()) > 2) {
            $tabs->removeTab(1);
        }
        $settle();
        expect($clip->bounds()->x)->toBe(0.0);

        // Disabled, it takes no press.
        $tabs->setSelected(0);
        $tabs->setEnabled(false);
        $settle();
        $send(tabEvent(NSEventType::LEFT_MOUSE_DOWN, $bar->tab($bar->order()[1])->view));
        $send(tabEvent(NSEventType::LEFT_MOUSE_UP, $bar->tab($bar->order()[1])->view));
        expect($mail())->toBe([])
            ->and($tabs->selected())->toBe(0);

        $tabs->remove();
        $settle();
        expect($log->records)->toBe([]);
    } finally {
        if ($pixels) {
            posi_mem_free($pixels);
        }
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
