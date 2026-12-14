<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSBox;
use NSRect;
use NSBoxType;
use Surface\Toolkits\UI\TKSeparator;

class AppkitSeparator extends TKSeparator
{
    protected NSBox $view;

    public function native(): NSBox { return $this->view; }

    protected function bootstrapNative(): void
    {
        $frame = $this->horizontal ? new NSRect(0, 0, 100, 1) : new NSRect(0, 0, 1, 100);
        $this->view = NSBox::initWithFrame($frame);
        $this->view->setBoxType(NSBoxType::SEPARATOR);
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setAlphaValue($enabled ? 1.0 : 0.5); }
    protected function destroyNative(): void { $this->view->removeFromSuperview(); }
}
