<?php

use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Contracts\Toolkits\Menus\ShortcutKey;
use Jovian\UIToolkits\Appkit\Menus\KeyEquivalent;
use Jovian\UIToolkits\Appkit\Menus\AppkitMenuBar;

/*
 * No window. The code points are Apple's, from NSEvent.h and NSText.h and the page on NSMenuItem's
 * keyEquivalent, written out here so that the mapping is not compared with itself.
 */

/** @return array<string, int> the code point of each key that has a name */
function namedKeyPoints(): array
{
    return [
        'Up' => 0xF700, 'Down' => 0xF701, 'Left' => 0xF702, 'Right' => 0xF703,
        'F1' => 0xF704, 'F2' => 0xF705, 'F3' => 0xF706, 'F4' => 0xF707, 'F5' => 0xF708, 'F6' => 0xF709,
        'F7' => 0xF70A, 'F8' => 0xF70B, 'F9' => 0xF70C, 'F10' => 0xF70D, 'F11' => 0xF70E, 'F12' => 0xF70F,
        'Home' => 0xF729, 'End' => 0xF72B, 'PageUp' => 0xF72C, 'PageDown' => 0xF72D,
        'Space' => 0x20, 'Enter' => 0x0D, 'Tab' => 0x09, 'Escape' => 0x1B, 'Backspace' => 0x08, 'Delete' => 0x7F,
    ];
}

it('gives every key the one character AppKit takes for it', function (ShortcutKey $key) {
    $character = KeyEquivalent::character($key);
    $expected = namedKeyPoints()[$key->value] ?? null;

    expect(mb_strlen($character))->toBe(1)
        ->and($character)->toBe(is_null($expected) ? strtolower($key->value) : mb_chr($expected));
})->with(ShortcutKey::cases());

it('gives no two keys the same character', function () {
    $characters = array_map(KeyEquivalent::character(...), ShortcutKey::cases());

    expect(array_unique($characters))->toHaveCount(count(ShortcutKey::cases()));
});

it('puts only the modifiers asked for in the mask', function (string $spec, array $flags) {
    $expected = array_sum(array_map(static fn (NSEventModifierFlags $flag): int => $flag->value, $flags));

    expect(KeyEquivalent::mask(Shortcut::of($spec)))->toBe($expected);
})->with([
    ['F5', []],
    ['Shift+F5', [NSEventModifierFlags::SHIFT]],
    ['Primary+S', [NSEventModifierFlags::COMMAND]],
    ['Primary+Shift+S', [NSEventModifierFlags::COMMAND, NSEventModifierFlags::SHIFT]],
    ['Primary+Shift+Home', [NSEventModifierFlags::COMMAND, NSEventModifierFlags::SHIFT]],
    ['Ctrl+Alt+Left', [NSEventModifierFlags::CONTROL, NSEventModifierFlags::OPTION]],
]);

it('builds a menu item with the key and the mask, and one without a shortcut with neither', function () {
    $native = new AppkitMenuBar();
    $native->sync(MenuBar::make(Menu::make(
        'Go',
        Item::make('First', 'go.first')->shortcut('Primary+Shift+Home'),
        Item::make('Again', 'go.again')->shortcut('F5'),
        Item::make('Plain', 'go.plain'),
    )), true, static function (): void {});

    [$first] = $native->itemsFor('go.first');
    [$again] = $native->itemsFor('go.again');
    [$plain] = $native->itemsFor('go.plain');

    expect($first->keyEquivalent())->toBe(mb_chr(0xF729))
        ->and($first->keyEquivalentModifierMask())->toBe(NSEventModifierFlags::COMMAND->value | NSEventModifierFlags::SHIFT->value)
        ->and($again->keyEquivalent())->toBe(mb_chr(0xF708))
        ->and($again->keyEquivalentModifierMask())->toBe(0)
        ->and($plain->keyEquivalent())->toBe('');

    $native->release();
});
