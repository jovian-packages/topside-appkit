<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSNotificationCenter;
use NSObject;
use NSTextField;
use ObjCTarget;
use Surface\Toolkits\UI\TKTextInput;

class AppkitTextInput extends TKTextInput
{
    protected NSTextField $view;

    protected ?ObjCTarget $target = null;

    protected ?NSObject $observer = null;

    public function native(): NSTextField { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSTextField::textFieldWithString($this->value);
        if (!is_null($this->placeholder)) {
            $this->view->setPlaceholderString($this->placeholder);
        }
        $this->target = new ObjCTarget(function (): void {
            $this->submitted($this->view->stringValue());
        });
        $this->view->setTarget($this->target);
        $this->view->setAction(ObjCTarget::ACTION);

        $this->observer = NSNotificationCenter::defaultCenter()->addObserverForNameObjectQueueUsingBlock(
            NSControlTextDidChangeNotification,
            $this->view,
            null,
            function (): void {
                $this->changed($this->view->stringValue());
            },
        );
    }

    protected function applyValue(string $value): void { $this->view->setStringValue($value); }
    protected function applyPlaceholder(?string $placeholder): void { $this->view->setPlaceholderString($placeholder ?? ''); }
    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        if (!is_null($this->observer)) {
            NSNotificationCenter::defaultCenter()->removeObserver($this->observer);
            $this->observer = null;
        }
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
