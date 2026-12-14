<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSView;
use NSObject;
use NSLayoutConstraint;
use NSNotificationCenter;
use Surface\Toolkits\UI\TKFlow;
use Surface\Toolkits\UI\TKPrimitive;

/**
 * Children placed left to right, wrapping to a new line at the view's width. AppKit has no
 * wrapping container short of a collection view, so the view places its children itself: each at
 * its fitting size, laid out again whenever the view's width or its children change. Its height
 * is a constraint kept equal to the lines it holds, which is what its parent's layout reads.
 */
class AppkitFlow extends TKFlow
{
    protected NSView $view;

    protected ?NSLayoutConstraint $height = null;

    protected ?NSObject $observer = null;

    protected float $laidOutWidth = -1.0;

    public function native(): NSView { return $this->view; }

    /**
     * The lines the children fall into at the view's present width.
     *
     * @return list<list<NSView>>
     */
    public function lines(): array
    {
        return $this->arrange($this->view->bounds()->width)['lines'];
    }

    protected function bootstrapNative(): void
    {
        $this->view = NSView::initWithFrame(new NSRect(0, 0, 200, 0));
        $this->height = $this->view->heightAnchor()->constraintEqualToConstant(0.0);
        $this->height->setActive(true);

        $this->view->setPostsFrameChangedNotifications(true);
        $this->observer = NSNotificationCenter::defaultCenter()->addObserverForNameObjectQueueUsingBlock(
            NSViewFrameDidChangeNotification,
            $this->view,
            null,
            function (): void {
                if (!$this->isRemoved() && $this->view->bounds()->width !== $this->laidOutWidth) {
                    $this->layOut();
                }
            },
        );
    }

    protected function applySpacing(int $spacing): void { $this->layOut(); }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }

    protected function applyEnabled(bool $enabled): void { foreach ($this->children as $child) { $child->setEnabled($enabled); } }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $native->setTranslatesAutoresizingMaskIntoConstraints(true);
            $this->view->addSubview($native);
            $this->layOut();
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $native->removeFromSuperview();
            $this->layOut($child);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->layOut();
    }

    protected function destroyNative(): void
    {
        if (!is_null($this->observer)) {
            NSNotificationCenter::defaultCenter()->removeObserver($this->observer);
            $this->observer = null;
        }

        $this->view->removeFromSuperview();
    }

    /**
     * Places every child and sets the height constraint to the lines' total height.
     */
    private function layOut(?TKPrimitive $leaving = null): void
    {
        $width = $this->view->bounds()->width;
        $arranged = $this->arrange($width, $leaving);
        $this->laidOutWidth = $width;

        $total = $arranged['height'];
        $flipped = $this->view->isFlipped();
        $top = 0.0;

        foreach ($arranged['lines'] as $index => $line) {
            $lineHeight = $arranged['heights'][$index];
            $x = 0.0;

            foreach ($line as $native) {
                $size = $native->fittingSize();
                // An unflipped view counts y from its bottom edge, so a line's top is measured down from the total.
                $y = $flipped ? $top : $total - $top - $lineHeight;
                $native->setFrame(new NSRect($x, $y, $size->width, $size->height));
                $x += $size->width + $this->spacing;
            }

            $top += $lineHeight + $this->spacing;
        }

        $this->height?->setConstant($total);
    }

    /**
     * @return array{lines: list<list<NSView>>, heights: list<float>, height: float}
     */
    private function arrange(float $width, ?TKPrimitive $leaving = null): array
    {
        $lines = [];
        $heights = [];
        $line = [];
        $lineWidth = 0.0;
        $lineHeight = 0.0;

        foreach ($this->children as $child) {
            $native = $child->native();
            if ($child === $leaving || !$native instanceof NSView) {
                continue;
            }

            $size = $native->fittingSize();
            $needed = $line === [] ? $size->width : $lineWidth + $this->spacing + $size->width;

            if ($line !== [] && $width > 0.0 && $needed > $width) {
                $lines[] = $line;
                $heights[] = $lineHeight;
                $line = [];
                $lineHeight = 0.0;
                $needed = $size->width;
            }

            $line[] = $native;
            $lineWidth = $needed;
            $lineHeight = max($lineHeight, $size->height);
        }

        if ($line !== []) {
            $lines[] = $line;
            $heights[] = $lineHeight;
        }

        $height = array_sum($heights) + $this->spacing * max(0, count($lines) - 1);

        return ['lines' => $lines, 'heights' => $heights, 'height' => (float) $height];
    }
}
