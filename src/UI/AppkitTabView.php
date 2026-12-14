<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSView;
use NSRect;
use NSTabView;
use NSTabViewItem;
use ObjCDelegate;
use Surface\Toolkits\UI\TKTabView;
use Surface\Toolkits\UI\TKPrimitive;

class AppkitTabView extends TKTabView
{
    protected NSTabView $view;

    protected ?ObjCDelegate $delegate = null;

    /** @var array<string, NSTabViewItem> */
    protected array $tabItems = [];

    public function native(): NSTabView { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSTabView::initWithFrame(new NSRect(0, 0, 300, 200));
        $this->delegate = new ObjCDelegate('NSTabViewDelegate');
        $this->delegate->on('tabView:didSelectTabViewItem:', function ($tv, ?NSTabViewItem $item): void {
            if (is_null($item)) {
                return;
            }
            $idx = 0;
                foreach ($this->tabItems as $candidate) {
                    if ($candidate === $item) {
                        $this->tabChanged($idx);

                        return;
                    }
                    $idx++;
                }
        });
        $this->view->setDelegate($this->delegate);
    }

    protected function applySelected(int $index): void
    {
        $names = array_keys($this->tabItems);
        if (isset($names[$index])) {
            $this->view->selectTabViewItemWithIdentifier($names[$index]);
        }
    }

    protected function applyTitles(array $titles): void
    {
        $i = 0;
        foreach ($this->children as $child) {
            $item = $this->tabItems[$child->name()] ?? null;
            if (!is_null($item) && isset($titles[$i])) {
                $item->setLabel($titles[$i]);
            }
            $i++;
        }
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { foreach ($this->children as $child) { $child->setEnabled($enabled); } }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $index = count($this->tabItems);
            $item = NSTabViewItem::initWithIdentifier($child->name());
            $item->setLabel($this->titles[$index] ?? $child->name());
            $item->setView($native);
            $this->tabItems[$child->name()] = $item;
            $this->view->addTabViewItem($item);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $item = $this->tabItems[$child->name()] ?? null;
        if (!is_null($item)) {
            $this->view->removeTabViewItem($item);
            unset($this->tabItems[$child->name()]);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $item = $this->tabItems[$child->name()] ?? null;
        if (!is_null($item)) {
            $this->view->removeTabViewItem($item);
            $this->view->insertTabViewItemAtIndex($item, $index);
        }
    }

    protected function destroyNative(): void
    {
        $this->view->setDelegate(null);
        $this->delegate = null;
        $this->view->removeFromSuperview();
    }
}
