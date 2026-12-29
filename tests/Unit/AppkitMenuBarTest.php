<?php

use Jovian\UIToolkits\Appkit\Menus\AppkitMenuBar;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;

it('builds, updates, and releases a native AppKit NSMenu bar from a MenuBar DTO', function () {
    $bar = MenuBar::make(
        Menu::make(
            'File',
            Item::make('New', 'file.new')->shortcut('Primary+N'),
            Separator::make(),
            Toggle::make('Wrap', 'view.wrap', true),
            Choice::make('view.theme', ['light' => 'Light', 'dark' => 'Dark'], 'dark'),
            StandardItem::quit(),
        ),
    );

    $native = new AppkitMenuBar();
    $activated = [];

    $native->sync($bar, true, function (string $id, bool|string|null $value = null) use (&$activated): void {
        $activated[] = [$id, $value];
    });

    expect($native->menu()->numberOfItems())->toBe(1)
        ->and($native->itemsFor('file.new'))->toHaveCount(1)
        ->and($native->itemsFor('view.wrap'))->toHaveCount(1)
        ->and($native->itemsFor('view.theme'))->toHaveCount(2)
        ->and($native->itemsFor('standard.quit'))->toHaveCount(1);

    $native->release();

    expect($native->menu()->numberOfItems())->toBe(0)
        ->and($native->itemsFor('file.new'))->toBe([]);
});

it('makes the standard items of an Edit menu act on what has the keyboard, with their usual keys', function () {
    $activated = [];
    $native = new AppkitMenuBar();
    $native->sync(MenuBar::make(StandardItem::editMenu(), Menu::make('More', StandardItem::pasteAndMatchStyle())), true, function (string $id) use (&$activated): void {
        $activated[] = $id;
    });
    $found = fn (string $id): array => [
        $native->itemsFor($id)[0]->action(), is_null($native->itemsFor($id)[0]->target()),
        $native->itemsFor($id)[0]->keyEquivalent(), $native->itemsFor($id)[0]->keyEquivalentModifierMask(),
    ];
    [$command, $shift, $option] = [NSEventModifierFlags::COMMAND->value, NSEventModifierFlags::SHIFT->value, NSEventModifierFlags::OPTION->value];

    expect($found('standard.undo'))->toBe(['undo:', true, 'z', $command])
        ->and($found('standard.redo'))->toBe(['redo:', true, 'z', $command | $shift])
        ->and($found('standard.cut'))->toBe(['cut:', true, 'x', $command])
        ->and($found('standard.copy'))->toBe(['copy:', true, 'c', $command])
        ->and($found('standard.paste'))->toBe(['paste:', true, 'v', $command])
        ->and($found('standard.paste-and-match-style'))->toBe(['pasteAsPlainText:', true, 'v', $command | $shift | $option])
        ->and($found('standard.select-all'))->toBe(['selectAll:', true, 'a', $command])
        ->and($activated)->toBe([]);

    $native->release();
});

it('leaves an Edit item to an application that gave it an id of its own, and any other standard item', function () {
    $native = new AppkitMenuBar();
    $native->sync(MenuBar::make(Menu::make('Edit', StandardItem::copy('board.copy')->shortcut('Primary+C'), StandardItem::minimize())), true, fn () => null);

    expect($native->itemsFor('board.copy')[0]->action())->toBe(ObjCTarget::ACTION)
        ->and($native->itemsFor('standard.minimize')[0]->action())->toBe(ObjCTarget::ACTION);

    $native->release();
});
