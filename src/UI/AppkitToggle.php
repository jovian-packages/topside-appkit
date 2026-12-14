<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSSwitch;
use ObjCTarget;
use NSControlStateValue;
use Surface\Toolkits\UI\TKToggle;

class AppkitToggle extends TKToggle
{
    protected NSSwitch $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSSwitch { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSSwitch::initWithFrame(new NSRect(0, 0, 38, 22));
        $this->view->setState($this->on ? NSControlStateValue::ON : NSControlStateValue::OFF);
        $this->target = new ObjCTarget(function (): void {
            $this->toggled($this->view->state() === NSControlStateValue::ON);
        });
        $this->view->setTarget($this->target);
        $this->view->setAction(ObjCTarget::ACTION);
    }

    protected function applyOn(bool $on): void { $this->view->setState($on ? NSControlStateValue::ON : NSControlStateValue::OFF); }
    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
