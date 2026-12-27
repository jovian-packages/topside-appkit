<?php

namespace Jovian\UIToolkits\Appkit\Menus;

use Closure;
use NSMenu;
use NSMenuItem;
use NSApplication;
use Surface\Toolkits\Menus\Menu;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\Menus\MenuDefinition;
use Jovian\UIToolkits\Appkit\Concerns\BuildsMenus;

class AppkitMenuBar implements NativeMenuBar
{
    use BuildsMenus;

    protected NSMenu $main;

    protected bool $released = false;

    public function __construct()
    {
        $this->main = $this->makeMenu('MainMenu');
    }

    public function menu(): NSMenu
    {
        return $this->main;
    }

    public function sync(MenuDefinition $bar, bool $mac, Closure $onActivate): void
    {
        if ($this->released) {
            return;
        }

        $this->main->removeAllItems();
        $this->targets = [];
        $this->itemsById = [];

        foreach ($bar->menus() as $menu) {
            if (!$menu instanceof Menu || !$menu->shownOn($mac)) {
                continue;
            }

            $topItem = NSMenuItem::initWithTitleActionKeyEquivalent($menu->title, null, '');
            $topItem->setEnabled($menu->enabled);

            $submenu = $this->makeMenu($menu->title);
            $this->populateMenu($submenu, $menu->items, $menu->enabled, $mac, $onActivate);
            $topItem->setSubmenu($submenu);
            $this->main->addItem($topItem);

            if (!is_null($menu->id)) {
                $this->itemsById[$menu->id] = [$topItem];
            }
        }
    }

    public function show(): void
    {
        if ($this->released) {
            return;
        }

        NSApplication::sharedApplication()->setMainMenu($this->main);
    }

    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;
        $this->main->removeAllItems();
        $this->targets = [];
        $this->itemsById = [];
    }

    public function supports(StandardKind $kind): bool
    {
        return true;
    }
}
