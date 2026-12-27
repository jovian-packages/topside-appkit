<?php

namespace Jovian\UIToolkits\Appkit\Menus;

use NSMenu;
use NSView;
use Surface\Toolkits\Menus\Menu;
use Jovian\UIToolkits\Appkit\Concerns\BuildsMenus;
use Jovian\UIToolkits\Appkit\Concerns\CountsFromTheTop;

/**
 * One menu that pops up at a point of a view, from when it is asked for until it has closed.
 */
class AppkitContextMenu
{
    use BuildsMenus;
    use CountsFromTheTop;

    protected NSMenu $menu;

    /** @var array{0: string, 1: ?string}|null the item chosen, with the option of a choice */
    protected ?array $chosen = null;

    protected bool $open = false;

    protected bool $cancelled = false;

    /**
     * @param float $x points from the view's upper-left corner, as is $y
     */
    public function __construct(
        Menu $menu,
        protected NSView $view,
        protected float $x,
        protected float $y,
    ) {
        $this->menu = $this->makeMenu($menu->title);
        $this->populateMenu($this->menu, $menu->items, $menu->enabled, true, function (string $id, ?string $option): void {
            $this->chosen = [$id, $option];
        });
    }

    public function menu(): NSMenu
    {
        return $this->menu;
    }

    public function isOpen(): bool
    {
        return $this->open;
    }

    /**
     * @return array{0: string, 1: ?string}|null the item chosen, with the option of a choice; null for none
     */
    public function chosen(): ?array
    {
        return $this->chosen;
    }

    /**
     * Pops the menu up and follows it until it closes, which AppKit does before it returns. One that was
     * cancelled first does not open.
     *
     * @return bool false when the view has left its window since the menu was asked for
     */
    public function open(): bool
    {
        $window = $this->view->window();

        if (!$this->cancelled && !is_null($window)) {
            $this->open = true;

            try {
                $this->menu->popUpMenuPositioningItemAtLocationInView(null, $this->pointOf($this->view, $this->x, $this->y), $this->view);
            } finally {
                $this->open = false;
            }
        }

        return $this->cancelled || !is_null($window);
    }

    /**
     * Closes the menu, or has it never open.
     */
    public function cancel(): void
    {
        $this->cancelled = true;

        if ($this->open) {
            $this->menu->cancelTracking();
        }
    }
}
