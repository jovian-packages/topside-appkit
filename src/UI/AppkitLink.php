<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSButton;
use ObjCTarget;
use Surface\Toolkits\UI\TKLink;

class AppkitLink extends TKLink
{
    protected NSButton $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSButton { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->target = new ObjCTarget(function (): void {
            $this->clicked();
        });
        $this->view = NSButton::buttonWithTitleTargetAction($this->text, $this->target, ObjCTarget::ACTION);
        $this->view->setBordered(false);
    }

    protected function applyText(string $text): void { $this->view->setTitle($text); }
    protected function applyUrl(string $url): void { $this->view->setToolTip($url); }
    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
