<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use ObjCTarget;
use NSSegmentedControl;
use Surface\Toolkits\UI\TKSegmentedControl;

class AppkitSegmentedControl extends TKSegmentedControl
{
    protected NSSegmentedControl $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSSegmentedControl { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSSegmentedControl::initWithFrame(new NSRect(0, 0, 200, 24));
        $this->applySegments($this->segments);
        $this->applySelected($this->selected);
        $this->target = new ObjCTarget(function (): void {
            $this->changed($this->view->selectedSegment());
        });
        $this->view->setTarget($this->target);
        $this->view->setAction(ObjCTarget::ACTION);
    }

    protected function applySegments(array $segments): void
    {
        $this->view->setSegmentCount(count($segments));
        foreach ($segments as $index => $label) {
            $this->view->setLabelForSegment($label, $index);
        }
    }

    protected function applySelected(int $index): void
    {
        if ($index >= 0 && $index < count($this->segments)) {
            $this->view->setSelectedSegment($index);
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
