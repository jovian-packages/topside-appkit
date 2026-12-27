<?php

namespace Jovian\UIToolkits\Appkit\UI;

use Closure;
use NSRect;
use NSColor;
use NSImage;
use NSEvent;
use NSButton;
use ObjCTarget;
use NSTextField;
use NSImageView;
use NSStackView;
use NSEdgeInsets;
use ObjCFocusView;
use NSLineBreakMode;
use NSLayoutConstraint;
use NSCellImagePosition;
use NSStackViewDistribution;
use NSLayoutConstraintOrientation;
use Surface\Contracts\Toolkits\UI\Tab;

/**
 * One tab in the bar of a tab view: a close button, the title and the mark, in a view that hands on what the
 * pointer does on it. A label and an image view pass a press and a drag on to the view holding them.
 *
 * Neither the view nor its button takes the keyboard.
 */
final class AppkitTab
{
    public readonly ObjCFocusView $view;

    public readonly NSTextField $label;

    public readonly NSButton $button;

    public readonly NSImageView $mark;

    private ObjCTarget $target;

    /**
     * @param Closure(): void $closed called as the close button is pressed
     */
    public function __construct(Closure $closed)
    {
        $this->view = ObjCFocusView::initWithFrame(new NSRect(0, 0, 0, 0));
        $this->view->setTranslatesAutoresizingMaskIntoConstraints(false);
        $this->view->setWantsLayer(true);
        $this->view->layer()?->setCornerRadius(6.0);

        $this->target = new ObjCTarget($closed);
        $this->button = NSButton::buttonWithTitleTargetAction('', $this->target, ObjCTarget::ACTION);
        $this->button->setImage(NSImage::imageWithSystemSymbolNameAccessibilityDescription('xmark', null));
        $this->button->setImagePosition(NSCellImagePosition::IMAGE_ONLY);
        $this->button->setBordered(false);
        $this->button->setRefusesFirstResponder(true);

        // The title takes what the two others leave, and is cut before it widens the tab.
        $this->label = NSTextField::labelWithString('');
        $this->label->setLineBreakMode(NSLineBreakMode::TRUNCATING_TAIL);
        $this->label->setContentHuggingPriorityForOrientation(1.0, NSLayoutConstraintOrientation::HORIZONTAL);
        $this->label->setContentCompressionResistancePriorityForOrientation(1.0, NSLayoutConstraintOrientation::HORIZONTAL);

        $this->mark = NSImageView::imageViewWithImage(NSImage::imageWithSystemSymbolNameAccessibilityDescription('circle.fill', null));

        $row = NSStackView::stackViewWithViews([$this->button, $this->label, $this->mark]);
        $row->setDistribution(NSStackViewDistribution::FILL);
        $row->setSpacing(5.0);
        $row->setEdgeInsets(new NSEdgeInsets(0.0, 8.0, 0.0, 8.0));
        $this->view->addSubview($row);

        // Wished for less than the 250 a stack hugs its content with, so a bar never widens what holds it.
        $wide = $this->view->widthAnchor()->constraintEqualToConstant(180.0);
        $wide->setPriority(230.0);

        NSLayoutConstraint::activateConstraints([
            $row->topAnchor()->constraintEqualToAnchor($this->view->topAnchor()),
            $row->bottomAnchor()->constraintEqualToAnchor($this->view->bottomAnchor()),
            $row->leadingAnchor()->constraintEqualToAnchor($this->view->leadingAnchor()),
            $row->trailingAnchor()->constraintEqualToAnchor($this->view->trailingAnchor()),
            $this->button->widthAnchor()->constraintEqualToConstant(14.0),
            $this->button->heightAnchor()->constraintEqualToConstant(14.0),
            $this->mark->widthAnchor()->constraintEqualToConstant(8.0),
            $this->mark->heightAnchor()->constraintEqualToConstant(8.0),
            $this->view->heightAnchor()->constraintEqualToConstant(26.0),
            $this->view->widthAnchor()->constraintGreaterThanOrEqualToConstant(96.0),
            $wide,
        ]);
    }

    /**
     * Hands on what the left button and the wheel do on the tab.
     *
     * @param Closure(NSEvent): bool $down
     * @param Closure(NSEvent): bool $dragged
     * @param Closure(NSEvent): bool $up
     * @param Closure(NSEvent): bool $scrolled
     */
    public function hear(Closure $down, Closure $dragged, Closure $up, Closure $scrolled): void
    {
        $this->view->on('mouseDown:', $down);
        $this->view->on('mouseDragged:', $dragged);
        $this->view->on('mouseUp:', $up);
        $this->view->on('scrollWheel:', $scrolled);
    }

    /**
     * The gray of the selected tab is see-through, so it stands out on a light and on a dark window alike: a
     * layer's color does not follow the window's appearance, as the title's does.
     */
    public function show(Tab $tab, bool $closable, bool $selected, bool $enabled): void
    {
        $this->label->setStringValue($tab->title);
        $this->label->setTextColor(match (true) {
            !$enabled => NSColor::disabledControlTextColor(),
            $selected => NSColor::labelColor(),
            default => NSColor::secondaryLabelColor(),
        });
        $this->view->setToolTip($tab->title);
        $this->mark->setHidden(!$tab->changed);
        $this->button->setHidden(!$closable);
        $this->button->setEnabled($enabled);
        $this->view->layer()?->setBackgroundColor($selected ? NSColor::colorWithRedGreenBlueAlpha(0.5, 0.5, 0.5, 0.3)->CGColor() : null);
    }

    /**
     * Takes the tab out of its bar. Its handlers hold the bar, so they are taken off here.
     */
    public function release(): void
    {
        foreach (['mouseDown:', 'mouseDragged:', 'mouseUp:', 'scrollWheel:'] as $selector) {
            $this->view->off($selector);
        }

        $this->button->setTarget(null);
        $this->view->removeFromSuperview();
    }
}
