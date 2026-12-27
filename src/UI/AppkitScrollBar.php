<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSScroller;
use ObjCTarget;
use NSControlSize;
use NSScrollerPart;
use NSScrollerStyle;
use Surface\Toolkits\UI\TKScrollBar;

/**
 * An NSScroller on its own, with no scroll view to manage it.
 *
 * It has the legacy style, whose bar is always on show and has room of its own in the layout. AppKit shows
 * and hides an overlay bar only for a scroll view, which knows when its content moves.
 *
 * A scroller runs the way its first frame does and stays so whatever size it is given later, so it is made
 * with a frame that is long the right way. Its thickness is AppKit's for the style, and its length is the
 * layout's.
 */
class AppkitScrollBar extends TKScrollBar
{
    protected NSScroller $view;

    /** What a person does to the scroller calls. The scroller does not keep it. */
    protected ?ObjCTarget $target = null;

    public function native(): NSScroller { return $this->view; }

    protected function bootstrapNative(): void
    {
        $thickness = NSScroller::scrollerWidthForControlSizeScrollerStyle(NSControlSize::REGULAR, NSScrollerStyle::LEGACY);
        $length = 10 * $thickness;

        $this->view = NSScroller::initWithFrame($this->horizontal ? new NSRect(0, 0, $length, $thickness) : new NSRect(0, 0, $thickness, $length));
        $this->view->setScrollerStyle(NSScrollerStyle::LEGACY);
        $this->view->setTranslatesAutoresizingMaskIntoConstraints(false);
        ($this->horizontal ? $this->view->heightAnchor() : $this->view->widthAnchor())
            ->constraintEqualToConstant($thickness)
            ->setActive(true);

        $this->target = new ObjCTarget(function (): void {
            $this->used();
        });
        $this->view->setTarget($this->target);
        $this->view->setAction(ObjCTarget::ACTION);

        $this->applyRange($this->maximum, $this->page);
    }

    /**
     * A person used the scroller. A click in the track moves by a page or puts the knob where the click was,
     * as they have set it for the system; the scroller moves its knob by itself only for the second.
     */
    private function used(): void
    {
        match ($this->view->hitPart()) {
            NSScrollerPart::KNOB, NSScrollerPart::KNOB_SLOT => $this->moved($this->view->doubleValue() * $this->maximum),
            NSScrollerPart::DECREMENT_PAGE => $this->paged(-1),
            NSScrollerPart::INCREMENT_PAGE => $this->paged(1),
            default => null,
        };
    }

    protected function applyValue(float $value): void
    {
        $this->view->setDoubleValue($this->scrolls() ? $value / $this->maximum : 0.0);
    }

    protected function applyRange(float $maximum, float $page): void
    {
        $this->view->setKnobProportion($this->proportion());
        $this->applyValue($this->value);
        $this->applyEnabled($this->isEnabled());
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled && $this->scrolls()); }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
