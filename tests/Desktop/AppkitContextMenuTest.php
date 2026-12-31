<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Voyager\Workflows\Runtimes\LoopRuntime;
use Surface\Drawing\PixelSurface;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\Separator;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\Menus\MenuMail;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasReleased;
use Surface\Contracts\Windowing\WindowOptions;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file: this test opens it and asserts everything on it. What happens while a
 * menu is open happens in turns of the application's loop, which is the only thing that runs then.
 */

function menuKey(NSWindow $window, NSEventType $type, string $characters, int $code): void
{
    NSApplication::sharedApplication()->postEventAtStart(NSEvent::keyEventWithTypeLocationModifierFlagsTimestampWindowNumberContextCharactersCharactersIgnoringModifiersIsARepeatKeyCode(
        $type, new NSPoint(0, 0), 0, 0.0, $window->windowNumber(), null, $characters, $characters, false, $code,
    ), false);
}

it('opens a menu at a point of a canvas and says how it ended, with the loop turning meanwhile', function () {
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
    $loop = LoopRuntime::standalone()->loop();
    $app->registerInstance('event-loop', $loop);

    $windowBridge = new AppkitWindowBridge($app);
    $windowBridge->bringOnline();
    $loop->resource('library', $windowBridge->factoryResource($loop->descriptor()));
    $toolkitBridge = new AppkitToolkitBridge($app);
    $guard = null;

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit context menu', width: 420, height: 260)))->toBeTrue();
        $native = $window->nativeWindow();
        $kit = $toolkitBridge->kit($window);
        $root = $kit->column('root', 0, 20);
        $canvas = $root->canvas('stage', new PixelSurface());
        $canvas->setStyle(Style::empty()->withFill(Fill::BOTH)->withMinSize(new Size(120, 120)));
        $label = $root->label('line', 'A line under it');
        $canvas->listen(CanvasEvent::PRESS, CanvasEvent::RELEASE);

        for ($tries = 0; $tries < 150 && !($canvas->drawable() && $native->isKeyWindow()); $tries++) {
            $windowBridge->commit(0.02);
        }
        expect($native->isKeyWindow())->toBeTrue(implode(' ', $log->records));

        $api = $toolkitBridge->api();
        $drain = static fn (): array => array_values(array_filter(
            $toolkitBridge->mailbox()->drain(),
            static fn (object $mail): bool => $mail instanceof PrimitiveMail || $mail instanceof MenuMail
                || $mail instanceof ContextMenuClosed || $mail instanceof WindowClosed,
        ));
        $menu = Menu::make(
            'Row',
            Item::make('Open row 3', 'row.open'),
            Item::make('Delete', 'row.delete')->disabled(),
            Separator::make(),
            Toggle::make('Marked', 'row.marked', true),
            Toggle::make('Hidden', 'row.hidden'),
            Menu::make('Sort', Choice::make('row.sort', ['name' => 'Name', 'date' => 'Date'], 'date')),
        );
        $heard = [];
        $hear = function (ContextMenuClosed $closed) use (&$heard): void {
            $heard[] = [$closed->path, $closed->id];
        };

        // The loop's turns while a menu is open, and what the test does in each.
        $turns = 0;
        $mode = null;
        $each = null;
        $loop->every(0.02, function () use ($api, &$turns, &$mode, &$each): void {
            if ($api->contextMenu()?->isOpen()) {
                $turns++;
                $mode = CFRunLoop::getCurrent()->copyCurrentMode();
                $each($turns, $api->contextMenu());
            }
        }, 'watch');

        // Closes a menu the loop does not, so the test fails and does not wait for ever.
        $late = 0;
        $giveUp = new ObjCTarget(function () use ($api, &$late): void {
            if ($api->contextMenu()?->isOpen()) {
                $late++;
                $api->contextMenu()->menu()->cancelTracking();
            }
        });
        $guard = NSTimer::timerWithTimeIntervalTargetSelectorUserInfoRepeats(6.0, $giveUp, ObjCTarget::ACTION, null, true);
        NSRunLoop::mainRunLoop()->addTimerForMode($guard, NSRunLoopCommonModes);

        // A secondary click, whose release has not come when the view asks for the menu.
        $view = $canvas->native();
        $content = $view->convertRectToView($view->bounds(), null);
        $drain();
        NSApplication::sharedApplication()->sendEvent(NSEvent::mouseEventWithTypeLocationModifierFlagsTimestampWindowNumberContextEventNumberClickCountPressure(
            NSEventType::RIGHT_MOUSE_DOWN, new NSPoint($content->x + 30.0, $content->y + $content->height - 40.0), 0, 0.0, $native->windowNumber(), null, 0, 1, 1.0,
        ));
        $of = ['main', 'root.stage', $canvas->uuid()];
        [$press] = $drain();
        expect($press)->toEqual(new CanvasPressed(...[...$of, 30.0, 40.0, PointerButton::RIGHT, 1, new Modifiers()]));

        $kit->contextMenu($canvas, $menu, $press->x, $press->y, $hear);

        // Asked for, and not open: the thread is not AppKit's until the bridge's next pass of events.
        expect($api->contextMenu()?->isOpen())->toBeFalse()
            ->and($heard)->toBe([]);

        // An item chosen as a person does from the keyboard: down to it, then Return.
        $before = array_map(static fn (NSWindow $one): int => $one->pointer(), NSApplication::sharedApplication()->windows());
        $frames = [];
        $read = [];
        $each = function (int $turn, $open) use ($native, $before, &$frames, &$read): void {
            if ($turn === 10) {
                foreach (NSApplication::sharedApplication()->windows() as $one) {
                    if (!in_array($one->pointer(), $before, true) && $one->isVisible()) {
                        $frames[] = $one->frame();
                    }
                }
                foreach (['row.open', 'row.delete', 'row.marked', 'row.hidden', 'row.sort'] as $id) {
                    $read[$id] = array_map(static fn (NSMenuItem $item): array => [$item->title(), $item->isEnabled(), $item->state()], $open->itemsFor($id));
                }
                menuKey($native, NSEventType::KEY_DOWN, mb_chr(NSDownArrowFunctionKey), 125);
                menuKey($native, NSEventType::KEY_UP, mb_chr(NSDownArrowFunctionKey), 125);
            }
            if ($turn === 20) {
                menuKey($native, NSEventType::KEY_DOWN, "\r", 36);
                menuKey($native, NSEventType::KEY_UP, "\r", 36);
            }
        };
        $windowBridge->commit(0.02);

        // AppKit puts the corner of the menu's content at the point. The menu's own edge lies a little above it.
        $at = $native->convertRectToScreen(new NSRect($content->x + 30.0, $content->y + $content->height - 40.0, 0.0, 0.0));
        expect($frames)->toHaveCount(1)
            ->and($frames[0]->x)->toEqualWithDelta($at->x, 1.0)
            ->and($frames[0]->y + $frames[0]->height)->toEqualWithDelta($at->y, 12.0);

        expect($late)->toBe(0)
            ->and($turns)->toBeGreaterThanOrEqual(20)
            ->and($mode)->toBe(NSEventTrackingRunLoopMode)
            ->and($heard)->toBe([['root.stage', 'row.open']])
            ->and($api->contextMenu())->toBeNull()
            ->and($drain())->toEqual([
                new CanvasReleased(...[...$of, 30.0, 40.0, PointerButton::RIGHT, 1, new Modifiers()]),
                new MenuItemClicked('main', 'row.open'),
                new ContextMenuClosed(...[...$of, 'row.open']),
            ]);

        expect($read)->toBe([
            'row.open' => [['Open row 3', true, NSControlStateValue::OFF]],
            'row.delete' => [['Delete', false, NSControlStateValue::OFF]],
            'row.marked' => [['Marked', true, NSControlStateValue::ON]],
            'row.hidden' => [['Hidden', true, NSControlStateValue::OFF]],
            'row.sort' => [['Name', true, NSControlStateValue::OFF], ['Date', true, NSControlStateValue::ON]],
        ]);

        // Closed with nothing chosen.
        $heard = [];
        $turns = 0;
        $each = static function (int $turn, $open): void {
            if ($turn === 5) {
                $open->menu()->cancelTracking();
            }
        };
        $kit->contextMenu($label, $menu, 0.0, 0.0, $hear);
        $windowBridge->commit(0.02);
        expect($heard)->toBe([['root.line', null]])
            ->and($drain())->toEqual([new ContextMenuClosed('main', 'root.line', $label->uuid())]);

        // Another asked for while one is open: the first is answered, and the second opens on the next pass.
        $heard = [];
        $turns = 0;
        $each = static function (int $turn) use ($kit, $canvas, $menu, $hear): void {
            if ($turn === 5) {
                $kit->contextMenu($canvas, $menu, 5.0, 5.0, $hear);
            }
        };
        $kit->contextMenu($label, $menu, 0.0, 0.0, $hear);
        $windowBridge->commit(0.02);
        expect($heard)->toBe([['root.line', null]])
            ->and($api->contextMenu()?->isOpen())->toBeFalse();

        $turns = 0;
        $each = static function (int $turn, $open): void {
            if ($turn === 5) {
                $open->menu()->cancelTracking();
            }
        };
        $windowBridge->commit(0.02);
        expect($heard)->toBe([['root.line', null], ['root.stage', null]]);
        $drain();

        // One whose primitive goes before it opens never opens, and nothing is said.
        $heard = [];
        $turns = 0;
        $kit->contextMenu($label, $menu, 0.0, 0.0, $hear);
        $label->remove();
        $windowBridge->commit(0.0);
        expect($turns)->toBe(0)
            ->and($heard)->toBe([]);

        // What a turn throws while the menu is open comes out of the pass of events, and the menu is answered.
        $each = static function (int $turn, $open): void {
            if ($turn === 5) {
                $open->menu()->cancelTracking();

                throw new LogicException('from a turn');
            }
        };
        $kit->contextMenu($canvas, $menu, 5.0, 5.0, $hear);
        expect(fn () => $windowBridge->commit(0.02))->toThrow(LogicException::class, 'from a turn')
            ->and($heard)->toBe([['root.stage', null]]);
        $drain();

        // The window closed under an open menu takes the menu with it, and nothing is said of the menu.
        $heard = [];
        $turns = 0;
        $each = static function (int $turn) use ($window): void {
            if ($turn === 5) {
                $window->close();
            }
        };
        $kit->contextMenu($canvas, $menu, 5.0, 5.0, $hear);
        $windowBridge->commit(0.02);
        expect($late)->toBe(0)
            ->and($window->nativeWindow())->toBeNull()
            ->and($heard)->toBe([])
            ->and($drain())->toEqual([new WindowClosed('main')])
            ->and($log->records)->toBe([]);
    } finally {
        $guard?->invalidate();
        $loop->forget('library');
        $windowBridge->forgetResource();
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
