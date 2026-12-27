<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSSize;
use NSImage;
use ObjCTarget;
use NSPopUpButton;
use NSCellImagePosition;
use Surface\Toolkits\UI\TKDropdown;
use Surface\Contracts\Toolkits\UI\OptionIcon;

class AppkitDropdown extends TKDropdown
{
    protected NSPopUpButton $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSPopUpButton { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSPopUpButton::initWithFramePullsDown(new NSRect(0, 0, 160, 26), false);
        $this->applyOptions($this->options);
        $this->applySelected($this->selected);
        $this->target = new ObjCTarget(function (): void {
            $this->changed($this->view->indexOfSelectedItem());
        });
        $this->view->setTarget($this->target);
        $this->view->setAction(ObjCTarget::ACTION);
    }

    protected function applyOptions(array $options): void
    {
        $this->view->removeAllItems();
        foreach ($options as $option) {
            $this->view->addItemWithTitle($option);
        }
    }

    /**
     * Each option's icon is its menu item's image: the picture file when it has one, else AppKit's
     * own symbol of that name. Asked for the icon alone, the closed button shows the selected
     * item's image without its title; the open menu shows both.
     *
     * @param list<OptionIcon|null> $icons
     */
    protected function applyIcons(array $icons, bool $iconOnly): void
    {
        $menu = $this->view->menu();

        foreach (array_keys($this->options) as $index) {
            $menu?->itemAtIndex($index)?->setImage($this->image($icons[$index] ?? null));
        }

        $this->view->setImagePosition($iconOnly ? NSCellImagePosition::IMAGE_ONLY : NSCellImagePosition::IMAGE_LEADING);
    }

    protected function applySelected(int $index): void
    {
        if ($index >= 0 && $index < count($this->options)) {
            $this->view->selectItemAtIndex($index);
        }
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    private function image(?OptionIcon $icon): ?NSImage
    {
        if (!is_null($icon?->file) && is_file($icon->file)) {
            $image = NSImage::initWithContentsOfFile($icon->file);
            $image?->setSize(new NSSize(16.0, 16.0));

            return $image;
        }

        return is_null($icon?->symbol) || $icon->symbol === ''
            ? null
            : NSImage::imageWithSystemSymbolNameAccessibilityDescription($icon->symbol, null);
    }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
