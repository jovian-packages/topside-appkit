<?php

namespace Jovian\UIToolkits\Appkit\Concerns;

use Closure;
use NSMenu;
use NSMenuItem;
use ObjCTarget;
use NSControlStateValue;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Contracts\Toolkits\Menus\MenuNode;
use Jovian\UIToolkits\Appkit\Menus\EditingAction;
use Jovian\UIToolkits\Appkit\Menus\KeyEquivalent;

/**
 * Builds AppKit's menus from topside's, for the menu bar and a context menu alike.
 */
trait BuildsMenus
{
    /** @var list<ObjCTarget> retained for the lifetime of the menu items */
    protected array $targets = [];

    /** @var array<string, list<NSMenuItem>> */
    protected array $itemsById = [];

    /**
     * @return list<NSMenuItem>
     */
    public function itemsFor(string $id): array
    {
        return $this->itemsById[$id] ?? [];
    }

    /**
     * A menu that shows its items enabled as they are told to be. AppKit enables them by itself otherwise,
     * and setEnabled() has no effect.
     */
    protected function makeMenu(string $title): NSMenu
    {
        $menu = NSMenu::initWithTitle($title);
        $menu->setAutoenablesItems(false);

        return $menu;
    }

    /**
     * @param list<MenuNode> $nodes
     * @param Closure(string, ?string): void $onActivate given an item's id, and the option of a choice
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

                $submenu = $this->makeMenu($node->title);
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

            if ($node instanceof StandardItem && !is_null($editing = EditingAction::of($node))) {
                $item = $this->makeEditingItem($node->label, $ancestorsEnabled && $node->enabled, $editing);
                $target->addItem($item);
                $this->itemsById[$node->id] = [$item];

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

    /**
     * An item with no target of its own: AppKit offers its action to the view that has the keyboard, and to
     * those around it until one takes it.
     */
    private function makeEditingItem(string $label, bool $enabled, EditingAction $editing): NSMenuItem
    {
        $item = NSMenuItem::initWithTitleActionKeyEquivalent($label, $editing->selector, KeyEquivalent::character($editing->shortcut->key));
        $item->setKeyEquivalentModifierMask(KeyEquivalent::mask($editing->shortcut));
        $item->setEnabled($enabled);

        return $item;
    }

    protected function makeActionItem(
        string $label,
        bool $enabled,
        ?Shortcut $shortcut,
        Closure $handler,
    ): NSMenuItem {
        $key = is_null($shortcut) ? '' : KeyEquivalent::character($shortcut->key);
        $item = NSMenuItem::initWithTitleActionKeyEquivalent($label, ObjCTarget::ACTION, $key);

        if (!is_null($shortcut)) {
            $item->setKeyEquivalentModifierMask(KeyEquivalent::mask($shortcut));
        }

        $target = new ObjCTarget($handler);
        $this->targets[] = $target;

        $item->setTarget($target);
        $item->setEnabled($enabled);

        return $item;
    }
}
