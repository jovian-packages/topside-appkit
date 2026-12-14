<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSTextField;
use Surface\Toolkits\UI\TKLabel;

class AppkitLabel extends TKLabel
{
    protected NSTextField $view;

    public function native(): NSTextField
    {
        return $this->view;
    }

    protected function bootstrapNative(): void
    {
        $this->view = NSTextField::labelWithString($this->text);
    }

    protected function applyText(string $text): void
    {
        $this->view->setStringValue($text);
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
        $this->view->removeFromSuperview();
    }
}
