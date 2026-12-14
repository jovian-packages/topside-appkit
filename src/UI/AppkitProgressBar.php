<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSProgressIndicator;
use NSProgressIndicatorStyle;
use Surface\Toolkits\UI\TKProgressBar;

class AppkitProgressBar extends TKProgressBar
{
    protected NSProgressIndicator $view;

    public function native(): NSProgressIndicator { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSProgressIndicator::initWithFrame(new NSRect(0, 0, 200, 16));
        $this->view->setStyle(NSProgressIndicatorStyle::BAR);
        $this->view->setMinValue(0.0);
        $this->view->setMaxValue(1.0);
        $this->applyFraction($this->fraction);
    }

    protected function applyFraction(?float $fraction): void
    {
        if (is_null($fraction)) {
            $this->view->setIndeterminate(true);
            $this->view->startAnimation(null);
        } else {
            $this->view->setIndeterminate(false);
            $this->view->stopAnimation(null);
            $this->view->setDoubleValue($fraction);
        }
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setAlphaValue($enabled ? 1.0 : 0.5); }
    protected function destroyNative(): void { $this->view->removeFromSuperview(); }
}
