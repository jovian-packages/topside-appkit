<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSButton;
use ObjCTarget;
use Surface\Toolkits\UI\TKButton;

class AppkitButton extends TKButton
{
    protected NSButton $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSButton
    {
        return $this->view;
    }

    protected function bootstrapNative(): void
    {
        $this->target = new ObjCTarget(function (): void {
            $this->clicked();
        });
        $this->view = NSButton::buttonWithTitleTargetAction($this->label, $this->target, ObjCTarget::ACTION);
    }

    protected function applyLabel(string $label): void
    {
        $this->view->setTitle($label);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->view->setEnabled($enabled);
    }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
