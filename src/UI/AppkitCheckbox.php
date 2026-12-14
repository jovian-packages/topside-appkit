<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSButton;
use ObjCTarget;
use NSControlStateValue;
use Surface\Toolkits\UI\TKCheckbox;

class AppkitCheckbox extends TKCheckbox
{
    protected NSButton $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSButton { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->target = new ObjCTarget(function (): void {
            $this->toggled($this->view->state() === NSControlStateValue::ON);
        });
        $this->view = NSButton::checkboxWithTitleTargetAction($this->label, $this->target, ObjCTarget::ACTION);
        $this->view->setState($this->checked ? NSControlStateValue::ON : NSControlStateValue::OFF);
    }

    protected function applyLabel(string $label): void { $this->view->setTitle($label); }
    protected function applyChecked(bool $checked): void { $this->view->setState($checked ? NSControlStateValue::ON : NSControlStateValue::OFF); }
    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
