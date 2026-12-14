<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use ObjCTarget;
use NSPopUpButton;
use Surface\Toolkits\UI\TKDropdown;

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

    protected function applySelected(int $index): void
    {
        if ($index >= 0 && $index < count($this->options)) {
            $this->view->selectItemAtIndex($index);
        }
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
