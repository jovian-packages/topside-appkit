<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use ObjCTarget;
use NSComboBox;
use Surface\Toolkits\UI\TKComboBox;

class AppkitComboBox extends TKComboBox
{
    protected NSComboBox $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSComboBox { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSComboBox::initWithFrame(new NSRect(0, 0, 180, 26));
        $this->applyOptions($this->options);
        $this->applyValue($this->value);
        $this->target = new ObjCTarget(function (): void {
            $this->changed($this->view->stringValue());
        });
        $this->view->setTarget($this->target);
        $this->view->setAction(ObjCTarget::ACTION);
    }

    protected function applyValue(string $value): void { $this->view->setStringValue($value); }

    protected function applyOptions(array $options): void
    {
        $this->view->removeAllItems();
        foreach ($options as $option) {
            $this->view->addItemWithObjectValue($option);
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
