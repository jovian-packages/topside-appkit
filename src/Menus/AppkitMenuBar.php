<?php

namespace Jovian\UIToolkits\Appkit\Menus;

use Closure;
use NSMenu;
use NSMenuItem;
use ObjCTarget;
use NSApplication;
use NSControlStateValue;
use NSEventModifierFlags;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\Menus\MenuDefinition;

class AppkitMenuBar implements NativeMenuBar
{
    protected NSMenu $main;

    /** @var list<ObjCTarget> retained for the lifetime of the menu items */
    protected array $targets = [];

    /** @var array<string, list<NSMenuItem>> */
    protected array $itemsById = [];

    protected bool $released = false;

    public function __construct()
    {
        $this->main = NSMenu::initWithTitle('MainMenu');
        $this->main->setAutoenablesItems(false);
    }

    public function menu(): NSMenu
    {
        return $this->main;
    }

    /**
     * @return list<NSMenuItem>
     */
    public function itemsFor(string $id): array
    {
        return $this->itemsById[$id] ?? [];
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

            $submenu = NSMenu::initWithTitle($menu->title);
            $submenu->setAutoenablesItems(false);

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

    /**
     * @param list<MenuNode> $nodes
     */
    protected function populateMenu(
        NSMenu $target,
        array $nodes,
        bool $ancestorsEnabled,
        bool $mac,
        Closure $onActivate,
    ): void {
        foreach ($nodes as $node) {
            if (!$node->shownOn($mac)) {
                continue;
            }

            if ($node instanceof Separator) {
                $target->addItem(NSMenuItem::separatorItem());

                continue;
            }

            if ($node instanceof Menu) {
                $enabled = $ancestorsEnabled && $node->enabled;
                $item = NSMenuItem::initWithTitleActionKeyEquivalent($node->title, null, '');
                $item->setEnabled($enabled);

                $submenu = NSMenu::initWithTitle($node->title);
                $submenu->setAutoenablesItems(false);
                $this->populateMenu($submenu, $node->items, $enabled, $mac, $onActivate);
                $item->setSubmenu($submenu);
                $target->addItem($item);

                if (!is_null($node->id)) {
                    $this->itemsById[$node->id] = [$item];
                }

                continue;
            }

            if ($node instanceof Item) {
                $item = $this->makeActionItem(
                    $node->label,
                    $ancestorsEnabled && $node->enabled,
                    $node->shortcut,
                    static fn() => $onActivate($node->id, null),
                );
                $target->addItem($item);
                $this->itemsById[$node->id] = [$item];

                continue;
            }

            if ($node instanceof Toggle) {
                $item = $this->makeActionItem(
                    $node->label,
                    $ancestorsEnabled && $node->enabled,
                    $node->shortcut,
                    static fn() => $onActivate($node->id, null),
                );
                $item->setState($node->checked ? NSControlStateValue::ON : NSControlStateValue::OFF);
                $target->addItem($item);
                $this->itemsById[$node->id] = [$item];

                continue;
            }

            if ($node instanceof Choice) {
                $enabled = $ancestorsEnabled && $node->enabled;
                $items = [];

                foreach ($node->options as $optionValue => $optionLabel) {
                    $value = (string) $optionValue;
                    $item = $this->makeActionItem(
                        $optionLabel,
                        $enabled,
                        null,
                        static fn() => $onActivate($node->id, $value),
                    );
                    $item->setState($node->selected === $value ? NSControlStateValue::ON : NSControlStateValue::OFF);
                    $target->addItem($item);
                    $items[] = $item;
                }

                $this->itemsById[$node->id] = $items;

                continue;
            }

            if ($node instanceof StandardItem) {
                $item = $this->makeActionItem(
                    $node->label,
                    $ancestorsEnabled && $node->enabled,
                    $node->shortcut,
                    static fn() => $onActivate($node->id, null),
                );
                $target->addItem($item);
                $this->itemsById[$node->id] = [$item];

                continue;
            }

            if ($node instanceof About) {
                $item = $this->makeActionItem(
                    (string) $node->label,
                    $ancestorsEnabled && $node->enabled,
                    null,
                    static fn() => $onActivate($node->id, null),
                );
                $target->addItem($item);
                $this->itemsById[$node->id] = [$item];
            }
        }
    }

    protected function makeActionItem(
        string $label,
        bool $enabled,
        ?Shortcut $shortcut,
        Closure $handler,
    ): NSMenuItem {
        $key = is_null($shortcut) ? '' : strtolower($shortcut->key->value);
        $item = NSMenuItem::initWithTitleActionKeyEquivalent($label, ObjCTarget::ACTION, $key);

        if (!is_null($shortcut)) {
            $mask = 0;
            if ($shortcut->primary) {
                $mask |= NSEventModifierFlags::COMMAND->value;
            }
            if ($shortcut->ctrl) {
                $mask |= NSEventModifierFlags::CONTROL->value;
            }
            if ($shortcut->alt) {
                $mask |= NSEventModifierFlags::OPTION->value;
            }
            if ($shortcut->shift) {
                $mask |= NSEventModifierFlags::SHIFT->value;
            }
            $item->setKeyEquivalentModifierMask($mask);
        }

        $target = new ObjCTarget($handler);
        $this->targets[] = $target;

        $item->setTarget($target);
        $item->setEnabled($enabled);

        return $item;
    }
}
