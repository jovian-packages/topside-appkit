<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSSlider;
use ObjCTarget;
use Surface\Toolkits\UI\TKSlider;

class AppkitSlider extends TKSlider
{
    protected NSSlider $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSSlider { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->target = new ObjCTarget(function (): void {
            $this->changed($this->view->doubleValue());
        });
        $this->view = NSSlider::sliderWithValueMinValueMaxValueTargetAction(
            $this->value,
            $this->min,
            $this->max,
            $this->target,
            ObjCTarget::ACTION,
        );
    }

    protected function applyValue(float $value): void { $this->view->setDoubleValue($value); }
    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
