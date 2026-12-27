<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSView;
use NSStackView;
use NSUserInterfaceLayoutOrientation;
use Surface\Toolkits\UI\TKRow;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\Justify;
use Jovian\UIToolkits\Appkit\UI\Concerns\ArrangesChildren;

class AppkitRow extends TKRow
{
    use ArrangesChildren;

    protected NSStackView $view;

    public function native(): NSStackView
    {
        return $this->view;
    }

    protected function bootstrapNative(): void
    {
        $this->view = NSStackView::stackViewWithViews([]);
        $this->view->setOrientation(NSUserInterfaceLayoutOrientation::HORIZONTAL);
        $this->applySpacing($this->spacing);
        $this->applyPadding($this->padding);
    }

    protected function stack(): NSStackView
    {
        return $this->view;
    }

    protected function runsDown(): bool
    {
        return false;
    }

    protected function sharesEvenly(): bool
    {
        return $this->homogeneous;
    }

    protected function applyHomogeneous(bool $homogeneous): void
    {
        $this->arrange();
    }

    protected function holdsAt(): Justify
    {
        return $this->justify;
    }

    protected function applyJustify(Justify $justify): void
    {
        $this->arrange();
    }

    protected function applySpacing(int $spacing): void
    {
        $this->view->setSpacing((float) $spacing);
        $this->arrange();
    }

    protected function applyPadding(Insets $padding): void
    {
        $this->pad($padding);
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
            $this->arrange();
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->unplace($child->uuid());
            $this->view->removeArrangedSubview($native);
            $native->removeFromSuperview();
            $this->arrange();
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->view->removeArrangedSubview($native);
            $this->view->insertArrangedSubviewAtIndex($native, $index);
            // Taking a view out of the stack drops the constraints that held it across.
            $this->unplace($child->uuid());
            $this->arrange();
        }
    }

    protected function destroyNative(): void
    {
        $this->view->removeFromSuperview();
    }
}
