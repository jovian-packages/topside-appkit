<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSNotificationCenter;
use NSObject;
use NSView;
use NSRect;
use NSScrollView;
use Surface\Toolkits\UI\TKScrollView;
use Surface\Toolkits\UI\TKPrimitive;

class AppkitScrollView extends TKScrollView
{
    protected NSScrollView $view;

    protected ?NSObject $observer = null;

    public function native(): NSScrollView { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSScrollView::initWithFrame(new NSRect(0, 0, 200, 200));
        $this->view->setHasHorizontalScroller($this->horizontal);
        $this->view->setHasVerticalScroller($this->vertical);

        $contentView = $this->view->contentView();
        $contentView->setPostsBoundsChangedNotifications(true);
        $this->observer = NSNotificationCenter::defaultCenter()->addObserverForNameObjectQueueUsingBlock(
            NSViewBoundsDidChangeNotification,
            $contentView,
            null,
            function () use ($contentView): void {
                $bounds = $contentView->bounds();
                $this->scrolled(
                    (int) round($bounds->x),
                    (int) round($bounds->y),
                    (int) round($bounds->width),
                    (int) round($bounds->height),
                );
            },
        );
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { foreach ($this->children as $child) { $child->setEnabled($enabled); } }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->view->setDocumentView($native);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        if ($this->view->documentView() === $child->native()) {
            $this->view->setDocumentView(null);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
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
