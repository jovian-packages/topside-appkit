<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Input\Key;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Contracts\Toolkits\Mail\Menus\MenuMail;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Windowing\WindowOptions;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file. Its keys are ones that stand in the same place on every keyboard
 * layout, and their events are composed by the system from the key's code, so each carries the characters
 * and the flags a keyboard's own would.
 */

function shortcutPress(int $code, int $modifiers): void
{
    $source = CGEventSource::create(CGEventSourceStateID::PRIVATE);

    foreach ([true, false] as $down) {
        $key = CGEvent::createKeyboardEvent($source, $code, $down);
        $key->setFlags($key->getFlags() | $modifiers);
        NSApplication::sharedApplication()->sendEvent(NSEvent::eventWithCGEvent($key));
    }
}

it('posts an item\'s mail for a shortcut on a key with a name', function () {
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
        expect($window->open(new WindowOptions(title: 'AppKit shortcut keys', width: 320, height: 160)))->toBeTrue();
        $kit = $toolkitBridge->kit($window);
        $kit->column('root', 0, 20)->label('line', 'Shortcuts on named keys');
        $kit->setMenu(MenuBar::make(Menu::make(
            'Go',
            Item::make('First', 'go.first')->shortcut('Primary+Shift+Home'),
            Item::make('Again', 'go.again')->shortcut('F5'),
            Item::make('Back', 'go.back')->shortcut('Primary+Backspace'),
            Item::make('Remove', 'go.remove')->shortcut('Primary+Delete'),
        )));

        for ($tries = 0; $tries < 150 && !$window->nativeWindow()->isKeyWindow(); $tries++) {
            $windowBridge->commit(0.02);
        }
        expect($window->nativeWindow()->isKeyWindow())->toBeTrue(implode(' ', $log->records));

        $posted = static fn (): array => array_values(array_filter(
            $toolkitBridge->mailbox()->drain(),
            static fn (object $mail): bool => $mail instanceof MenuMail,
        ));
        $code = static fn (Key $key): int => array_find(range(0, 0x7F), static fn (int $code): bool => Key::fromDarwin($code) === $key);
        $command = NSEventModifierFlags::COMMAND->value;
        $shift = NSEventModifierFlags::SHIFT->value;
        $posted();

        shortcutPress($code(Key::HOME), $command | $shift);
        expect($posted())->toEqual([new MenuItemClicked('main', 'go.first')]);

        shortcutPress($code(Key::F5), 0);
        expect($posted())->toEqual([new MenuItemClicked('main', 'go.again')]);

        shortcutPress($code(Key::BACKSPACE), $command);
        expect($posted())->toEqual([new MenuItemClicked('main', 'go.back')]);

        shortcutPress($code(Key::DELETE), $command);
        expect($posted())->toEqual([new MenuItemClicked('main', 'go.remove')]);

        // Without its Shift it is another shortcut, which no item has.
        shortcutPress($code(Key::HOME), $command);
        expect($posted())->toBe([])
            ->and($log->records)->toBe([]);
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
