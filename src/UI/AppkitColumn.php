<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSView;
use NSStackView;
use NSEdgeInsets;
use NSUserInterfaceLayoutOrientation;
use Surface\Toolkits\UI\TKColumn;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Insets;

class AppkitColumn extends TKColumn
{
    protected NSStackView $view;

    public function native(): NSStackView
    {
        return $this->view;
    }

    protected function bootstrapNative(): void
    {
        $this->view = NSStackView::stackViewWithViews([]);
        $this->view->setOrientation(NSUserInterfaceLayoutOrientation::VERTICAL);
        $this->applySpacing($this->spacing);
        $this->applyPadding($this->padding);
    }

    protected function applySpacing(int $spacing): void
    {
        $this->view->setSpacing((float) $spacing);
    }

    protected function applyPadding(Insets $padding): void
    {
        $this->view->setEdgeInsets(new NSEdgeInsets(
            (float) $padding->top,
            (float) $padding->left,
            (float) $padding->bottom,
            (float) $padding->right,
        ));
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        foreach ($this->children as $child) {
            $child->setEnabled($enabled);
        }
    }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->view->addArrangedSubview($native);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->view->removeArrangedSubview($native);
            $native->removeFromSuperview();
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->view->removeArrangedSubview($native);
            $this->view->insertArrangedSubviewAtIndex($native, $index);
        }
    }

    protected function destroyNative(): void
    {
        $this->view->removeFromSuperview();
    }
}
