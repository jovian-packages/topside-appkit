<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSNotificationCenter;
use NSObject;
use NSView;
use NSRect;
use NSSplitView;
use Surface\Toolkits\UI\TKSplitView;
use Surface\Toolkits\UI\TKPrimitive;

class AppkitSplitView extends TKSplitView
{
    protected NSSplitView $view;

    protected ?NSObject $observer = null;

    public function native(): NSSplitView { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSSplitView::initWithFrame(new NSRect(0, 0, 300, 200));
        $this->view->setVertical($this->horizontal);

        $this->observer = NSNotificationCenter::defaultCenter()->addObserverForNameObjectQueueUsingBlock(
            NSSplitViewDidResizeSubviewsNotification,
            $this->view,
            null,
            function (): void {
                $subs = $this->view->subviews();
                if (count($subs) >= 1) {
                    $bounds = $this->view->bounds();
                    $total = $this->horizontal ? $bounds->width : $bounds->height;
                    $first = $subs[0]->frame();
                    $part = $this->horizontal ? $first->width : $first->height;
                    if ($total > 0.0) {
                        $this->moved(max(0.0, min(1.0, $part / $total)));
                    }
                }
            },
        );
    }

    protected function applyPosition(float $fraction): void
    {
        $bounds = $this->view->bounds();
        $extent = $this->horizontal ? $bounds->width : $bounds->height;
        $this->view->setPositionOfDividerAtIndex($extent * $fraction, 0);
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { foreach ($this->children as $child) { $child->setEnabled($enabled); } }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->view->addSubview($native);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $native->removeFromSuperview();
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->detachChildNative($child);
        $this->attachChildNative($child);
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
