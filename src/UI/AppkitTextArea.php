<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSNotificationCenter;
use NSObject;
use NSRect;
use NSTextView;
use Surface\Toolkits\UI\TKTextArea;

class AppkitTextArea extends TKTextArea
{
    protected NSTextView $view;

    protected ?NSObject $observer = null;

    public function native(): NSTextView { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSTextView::initWithFrame(new NSRect(0, 0, 200, 100));
        $this->view->setString($this->value);
        $this->view->setEditable(!$this->readOnly);

        $this->observer = NSNotificationCenter::defaultCenter()->addObserverForNameObjectQueueUsingBlock(
            NSTextDidChangeNotification,
            $this->view,
            null,
            function (): void {
                $this->changed($this->view->string());
            },
        );
    }

    protected function applyValue(string $value): void { $this->view->setString($value); }
    protected function applyReadOnly(bool $readOnly): void { $this->applyEditable(!$readOnly); }
    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->applyEditable($enabled && !$this->readOnly); }

    /**
     * A text view registers itself for drops, or takes that back, as it becomes editable or stops being so.
     * While its text area accepts files the types it took before are forgotten, so that a read-only one is not
     * given them back.
     */
    private function applyEditable(bool $editable): void
    {
        if ($this->view->isEditable() === $editable) {
            return;
        }

        $this->view->setEditable($editable);

        if ($this->acceptsFiles()) {
            $this->kit->api()->watchFileDrops($this, true);
        }
    }

    protected function destroyNative(): void
    {
        if (!is_null($this->observer)) {
            NSNotificationCenter::defaultCenter()->removeObserver($this->observer);
            $this->observer = null;
        }
        $this->view->removeFromSuperview();
    }
}
