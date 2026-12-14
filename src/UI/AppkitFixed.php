<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSView;
use NSRect;
use Surface\Toolkits\UI\TKFixed;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitive as PrimitiveContract;

class AppkitFixed extends TKFixed
{
    protected NSView $view;

    public function native(): NSView { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSView::initWithFrame(new NSRect(0, 0, 200, 200));
    }

    protected function applyChildFrame(PrimitiveContract $child, int $x, int $y, ?int $width, ?int $height): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $current = $native->frame();
            $native->setFrame(new NSRect(
                (float) $x,
                (float) $y,
                (float) ($width ?? $current->width),
                (float) ($height ?? $current->height),
            ));
        }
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

    protected function destroyNative(): void { $this->view->removeFromSuperview(); }
}
