<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSButton;
use ObjCTarget;
use NSButtonType;
use NSControlStateValue;
use Surface\Toolkits\UI\TKToggleButton;

class AppkitToggleButton extends TKToggleButton
{
    protected NSButton $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSButton { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->target = new ObjCTarget(function (): void {
            $this->toggled($this->view->state() === NSControlStateValue::ON);
        });
        $this->view = NSButton::buttonWithTitleTargetAction($this->label, $this->target, ObjCTarget::ACTION);
        $this->view->setButtonType(NSButtonType::PUSH_ON_PUSH_OFF);
        $this->view->setState($this->pressed ? NSControlStateValue::ON : NSControlStateValue::OFF);
    }

    protected function applyLabel(string $label): void { $this->view->setTitle($label); }
    protected function applyPressed(bool $pressed): void { $this->view->setState($pressed ? NSControlStateValue::ON : NSControlStateValue::OFF); }
    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
