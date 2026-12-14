<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSProgressIndicator;
use NSProgressIndicatorStyle;
use Surface\Toolkits\UI\TKSpinner;

class AppkitSpinner extends TKSpinner
{
    protected NSProgressIndicator $view;

    public function native(): NSProgressIndicator { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSProgressIndicator::initWithFrame(new NSRect(0, 0, 20, 20));
        $this->view->setStyle(NSProgressIndicatorStyle::SPINNING);
        $this->view->setIndeterminate(true);
        $this->applySpinning($this->spinning);
    }

    protected function applySpinning(bool $spinning): void
    {
        $spinning ? $this->view->startAnimation(null) : $this->view->stopAnimation(null);
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setAlphaValue($enabled ? 1.0 : 0.5); }
    protected function destroyNative(): void { $this->view->removeFromSuperview(); }
}
