<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSView;
use NSLayoutConstraintOrientation;
use Surface\Toolkits\UI\TKSpacer;

class AppkitSpacer extends TKSpacer
{
    protected NSView $view;

    public function native(): NSView
    {
        return $this->view;
    }

    protected function bootstrapNative(): void
    {
        $this->view = NSView::initWithFrame(new NSRect(0, 0, 0, 0));
        $this->view->setContentHuggingPriorityForOrientation(1.0, NSLayoutConstraintOrientation::HORIZONTAL);
        $this->view->setContentHuggingPriorityForOrientation(1.0, NSLayoutConstraintOrientation::VERTICAL);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void {}

    protected function destroyNative(): void
    {
        $this->view->removeFromSuperview();
    }
}
