<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSView;
use NSRect;
use NSLayoutConstraint;
use Surface\Toolkits\UI\TKOverlay;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Align;

/**
 * Children laid over one another in one view. Each is placed by its own style: pinned to both
 * edges along an axis it fills, else at the start, the center or the end its `align` gives, with
 * its margin kept from the edge it is pinned to. A child that says nothing sits at the top left.
 * The first child is the lowest, and each later one lies over those before it.
 */
class AppkitOverlay extends TKOverlay
{
    protected NSView $view;

    /** @var array<string, array{0: string, 1: list<NSLayoutConstraint>}> each child's placement and constraints, by uuid */
    protected array $placed = [];

    public function native(): NSView { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSView::initWithFrame(new NSRect(0, 0, 200, 200));
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { foreach ($this->children as $child) { $child->setEnabled($enabled); } }

    /**
     * Places a child by its style as it is now. A child placed as it already is keeps its constraints.
     */
    public function placeChild(TKPrimitive $child): void
    {
        $view = $child->native();
        if (!$view instanceof NSView) {
            return;
        }

        $style = $child->style();
        $margin = $style->margin;
        $top = (float) ($margin?->top ?? 0);
        $right = (float) ($margin?->right ?? 0);
        $bottom = (float) ($margin?->bottom ?? 0);
        $left = (float) ($margin?->left ?? 0);

        $fillH = $style->fill === Fill::BOTH || $style->fill === Fill::HORIZONTAL;
        $fillV = $style->fill === Fill::BOTH || $style->fill === Fill::VERTICAL;
        $h = $fillH ? Align::FILL : ($style->align?->horizontal ?? Align::START);
        $v = $fillV ? Align::FILL : ($style->align?->vertical ?? Align::START);

        $signature = "{$h->value}|{$v->value}|{$top}|{$right}|{$bottom}|{$left}";
        $uuid = $child->uuid();
        if (isset($this->placed[$uuid]) && $this->placed[$uuid][0] === $signature) {
            return;
        }
        $this->unplace($uuid);

        $host = $this->view;
        $view->setTranslatesAutoresizingMaskIntoConstraints(false);

        $constraints = match ($h) {
            Align::FILL => [
                $view->leadingAnchor()->constraintEqualToAnchorConstant($host->leadingAnchor(), $left),
                $view->trailingAnchor()->constraintEqualToAnchorConstant($host->trailingAnchor(), -$right),
            ],
            Align::CENTER => [$view->centerXAnchor()->constraintEqualToAnchor($host->centerXAnchor())],
            Align::END => [$view->trailingAnchor()->constraintEqualToAnchorConstant($host->trailingAnchor(), -$right)],
            Align::START => [$view->leadingAnchor()->constraintEqualToAnchorConstant($host->leadingAnchor(), $left)],
        };

        array_push($constraints, ...match ($v) {
            Align::FILL => [
                $view->topAnchor()->constraintEqualToAnchorConstant($host->topAnchor(), $top),
                $view->bottomAnchor()->constraintEqualToAnchorConstant($host->bottomAnchor(), -$bottom),
            ],
            Align::CENTER => [$view->centerYAnchor()->constraintEqualToAnchor($host->centerYAnchor())],
            Align::END => [$view->bottomAnchor()->constraintEqualToAnchorConstant($host->bottomAnchor(), -$bottom)],
            Align::START => [$view->topAnchor()->constraintEqualToAnchorConstant($host->topAnchor(), $top)],
        });

        NSLayoutConstraint::activateConstraints($constraints);
        $this->placed[$uuid] = [$signature, $constraints];
    }

    /**
     * Places a child whose view has been replaced by another: its old constraints are let go
     * first, since they held the old view.
     */
    public function placeAgain(TKPrimitive $child): void
    {
        $this->unplace($child->uuid());
        $this->placeChild($child);
    }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->view->addSubview($native);
            $this->placeChild($child);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->unplace($child->uuid());
            $native->removeFromSuperview();
        }
    }

    /**
     * A view lies over the ones added before it, so a child that moves takes every child's view
     * out and puts them back in the children's order, the first lowest. A picture that comes in
     * after the badges laid over it is then under them, as its place among the children says.
     */
    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        foreach ($this->children as $each) {
            $this->detachChildNative($each);
        }

        foreach ($this->children as $each) {
            $this->attachChildNative($each);
        }
    }

    protected function destroyNative(): void { $this->view->removeFromSuperview(); }

    private function unplace(string $uuid): void
    {
        if (isset($this->placed[$uuid])) {
            NSLayoutConstraint::deactivateConstraints($this->placed[$uuid][1]);
            unset($this->placed[$uuid]);
        }
    }
}
