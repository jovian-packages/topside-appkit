<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSView;
use NSRect;
use NSPoint;
use NSObject;
use ObjCClipView;
use NSStackView;
use NSScrollView;
use NSLayoutConstraint;
use NSNotificationCenter;
use NSLayoutConstraintOrientation;
use NSUserInterfaceLayoutOrientation;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Toolkits\UI\TKScrollView;
use Jovian\UIToolkits\Appkit\UI\Concerns\ArrangesChildren;

/**
 * Children stacked in a view that scrolls. They are arranged in a stack view that is the scroll
 * view's document: down it when it scrolls up and down, along it when it scrolls only sideways.
 * The document is pinned to the top left of what is seen. Across an axis that does not scroll it
 * is as wide, or as high, as what is seen, so its children wrap and fill to the view's own size.
 *
 * AppKit counts a view's height up from its bottom, and its own clip view holds a document at the
 * bottom of what is seen. The scroll view is given a clip view that counts down from its top
 * instead, so content shorter than the view sits at its top, and content that grows or a view that
 * is resized stays as far down as it was.
 */
class AppkitScrollView extends TKScrollView
{
    use ArrangesChildren;

    protected NSScrollView $view;

    /** The document: the stack the children are arranged in. */
    protected NSStackView $content;

    /** @var list<NSObject> what watches the view scroll and the content and the view change size */
    protected array $observers = [];

    public function native(): NSScrollView { return $this->view; }

    protected function stack(): NSStackView
    {
        return $this->content;
    }

    protected function runsDown(): bool
    {
        return $this->vertical || !$this->horizontal;
    }

    protected function bootstrapNative(): void
    {
        $this->view = NSScrollView::initWithFrame(new NSRect(0, 0, 200, 200));
        $this->view->setHasHorizontalScroller($this->horizontal);
        $this->view->setHasVerticalScroller($this->vertical);
        // A bar is shown only while there is something to scroll to along it.
        $this->view->setAutohidesScrollers(true);

        // The clip view goes in before the document: a scroll view given a new one lets go of its document.
        // It draws no background, which the scroll view passes on to the clip view it has.
        $clip = ObjCClipView::initWithFrame($this->view->contentView()->frame());
        $clip->on('isFlipped', static fn (): bool => true);
        $this->view->setContentView($clip);
        $this->view->setDrawsBackground(false);

        $this->content = NSStackView::stackViewWithViews([]);
        $this->content->setOrientation($this->runsDown() ? NSUserInterfaceLayoutOrientation::VERTICAL : NSUserInterfaceLayoutOrientation::HORIZONTAL);
        $this->content->setSpacing((float) $this->spacing);
        $this->content->setTranslatesAutoresizingMaskIntoConstraints(false);
        // Along an axis it scrolls the content is as long as its children. Across one it does not scroll it
        // is as long as what is seen, so it lets go of its children's size there and never sizes the window.
        $this->content->setHuggingPriorityForOrientation($this->horizontal ? 750.0 : 1.0, NSLayoutConstraintOrientation::HORIZONTAL);
        $this->content->setHuggingPriorityForOrientation($this->vertical ? 750.0 : 1.0, NSLayoutConstraintOrientation::VERTICAL);
        $this->view->setDocumentView($this->content);

        $pins = [
            $this->content->topAnchor()->constraintEqualToAnchor($clip->topAnchor()),
            $this->content->leadingAnchor()->constraintEqualToAnchor($clip->leadingAnchor()),
        ];
        if (!$this->horizontal) {
            $pins[] = $this->content->trailingAnchor()->constraintEqualToAnchor($clip->trailingAnchor());
        }
        if (!$this->vertical) {
            $pins[] = $this->content->bottomAnchor()->constraintEqualToAnchor($clip->bottomAnchor());
        }
        NSLayoutConstraint::activateConstraints($pins);

        $clip->setPostsBoundsChangedNotifications(true);
        $clip->setPostsFrameChangedNotifications(true);
        $this->content->setPostsFrameChangedNotifications(true);

        $center = NSNotificationCenter::defaultCenter();
        $moved = function (): void {
            $this->moved();
        };
        $this->observers = [
            $center->addObserverForNameObjectQueueUsingBlock(NSViewBoundsDidChangeNotification, $clip, null, $moved),
            $center->addObserverForNameObjectQueueUsingBlock(NSViewFrameDidChangeNotification, $clip, null, $moved),
            $center->addObserverForNameObjectQueueUsingBlock(NSViewFrameDidChangeNotification, $this->content, null, $moved),
        ];
    }

    /**
     * The view scrolled, or the content or the view changed size: where the content is and how
     * much of it is seen is posted.
     */
    private function moved(): void
    {
        $seen = $this->view->contentView()->bounds();
        $whole = $this->content->frame();

        $this->scrolled(
            (int) round($seen->x - $whole->x),
            (int) round(max(0.0, $seen->y - $whole->y)),
            (int) round($seen->width),
            (int) round($seen->height),
        );
    }

    /**
     * Scrolls the clip view and has the scroll view bring its bars along. The clip view would go past the
     * content's end, so the offset is held to it here, with the window laid out first: content added in this
     * turn has no size until then.
     */
    protected function applyOffset(int $x, int $y): array
    {
        ($this->view->window()?->contentView() ?? $this->view)->layoutSubtreeIfNeeded();

        $clip = $this->view->contentView();
        $seen = $clip->bounds();
        $whole = $this->content->frame();

        $clip->scrollToPoint(new NSPoint(
            $this->horizontal ? $whole->x + min($x, max(0.0, $whole->width - $seen->width)) : $seen->x,
            $this->vertical ? $whole->y + min($y, max(0.0, $whole->height - $seen->height)) : $seen->y,
        ));
        $this->view->reflectScrolledClipView($clip);

        // The clip view's bounds have changed and moved() has kept where they are.
        return $this->offset;
    }

    protected function applySpacing(int $spacing): void
    {
        $this->content->setSpacing((float) $spacing);
        $this->arrange();
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { foreach ($this->children as $child) { $child->setEnabled($enabled); } }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->content->addArrangedSubview($native);
            $this->arrange();
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->unplace($child->uuid());
            $this->content->removeArrangedSubview($native);
            $native->removeFromSuperview();
            $this->arrange();
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $this->content->removeArrangedSubview($native);
            $this->content->insertArrangedSubviewAtIndex($native, $index);
            // Taking a view out of the stack drops the constraints that held it across.
            $this->unplace($child->uuid());
            $this->arrange();
        }
    }

    protected function destroyNative(): void
    {
        foreach ($this->observers as $observer) {
            NSNotificationCenter::defaultCenter()->removeObserver($observer);
        }
        $this->observers = [];
        $this->view->removeFromSuperview();
    }
}
