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
