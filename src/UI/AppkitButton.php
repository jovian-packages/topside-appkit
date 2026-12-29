<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSFont;
use NSSize;
use NSColor;
use NSImage;
use NSButton;
use ObjCTarget;
use NSBezelStyle;
use NSAttributedString;
use NSCellImagePosition;
use Surface\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;

class AppkitButton extends TKButton
{
    protected NSButton $view;

    /** An icon over the label is drawn at this many times the size of the label's text. */
    private float $iconScale = 1.7;

    protected ?ObjCTarget $target = null;

    /** The label's own font, null for AppKit's. */
    private ?NSFont $font = null;

    public function native(): NSButton
    {
        return $this->view;
    }

    protected function bootstrapNative(): void
    {
        $this->target = new ObjCTarget(function (): void {
            $this->clicked();
        });
        $this->view = NSButton::buttonWithTitleTargetAction($this->label, $this->target, ObjCTarget::ACTION);
        $this->view->setImageHugsTitle(true);
    }

    protected function applyLabel(string $label): void
    {
        $this->showTitle();
        $this->placeImage();
    }

    /**
     * A borderless button and a link are a title and an icon with no bezel; a link's title is in
     * AppKit's link color until a color of its own is styled onto it. A help button is AppKit's
     * round "?" button, which draws its own mark and takes no title.
     */
    protected function applyButtonStyle(ButtonStyle $style): void
    {
        $this->view->setBordered($style === ButtonStyle::PUSH || $style === ButtonStyle::HELP);
        $this->view->setBezelStyle($style === ButtonStyle::HELP ? NSBezelStyle::HELP_BUTTON : NSBezelStyle::PUSH);

        if (is_null($this->style()->color)) {
            $this->view->setContentTintColor($style === ButtonStyle::LINK ? NSColor::linkColor() : null);
        }

        $this->showTitle();
        $this->placeImage();
    }

    /**
     * A picture file is shown at the height of the title's text; a symbol is AppKit's own, drawn
     * at the button's font. Over the title both are larger than its text.
     */
    protected function applyIcon(?string $symbol, ?string $file, IconPosition $position): void
    {
        $image = null;

        if (!is_null($file) && is_file($file)) {
            $image = NSImage::initWithContentsOfFile($file);
            $points = $this->isIconAbove() ? $this->iconSize() : (float) (($this->style()->font?->size ?? 13) + 3);
            $image?->setSize(new NSSize($points, $points));
        } elseif (!is_null($symbol) && $symbol !== '') {
            $image = NSImage::imageWithSystemSymbolNameAccessibilityDescription($symbol, null);
        }

        $this->view->setImage($image);
        $this->placeImage();
    }

    /**
     * The label was given a font. With the icon over it, the button's own font is the icon's.
     */
    public function fontStyled(NSFont $font): void
    {
        $this->font = $font;

        if ($this->isIconAbove()) {
            $this->applyIcon($this->symbol, $this->icon, $this->iconPosition);
        } else {
            $this->view->setFont($font);
        }
    }

    /**
     * The button was given a color, which AppKit lays on its title and a template image alike.
     */
    public function colorStyled(NSColor $color): void
    {
        $this->view->setContentTintColor($color);
        $this->placeImage();
    }

    /**
     * A key equivalent of Return makes the button its window's default, drawn in the accent color.
     */
    protected function applyRole(ButtonRole $role): void
    {
        $this->view->setKeyEquivalent(match ($role) {
            ButtonRole::NORMAL => '',
            ButtonRole::DEFAULT, ButtonRole::DEFAULT_CANCEL => "\r",
            ButtonRole::CANCEL => "\x1b",
        });
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->view->setEnabled($enabled);

        if ($this->isIconAbove()) {
            $this->showTitleUnderIcon();
        }
    }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }

    private function showTitle(): void
    {
        $this->view->setTitle($this->buttonStyle === ButtonStyle::HELP ? '' : $this->label);
    }

    /**
     * Where the image sits by the title: alone when there is no title, where it was asked for when
     * there is, and nowhere when there is no image.
     */
    private function placeImage(): void
    {
        if ($this->view->imagePosition() === NSCellImagePosition::IMAGE_ABOVE && !$this->isIconAbove()) {
            $this->view->setFont($this->titleFont());
            // AppKit moves the image as a title is set, so the title comes first.
            $this->showTitle();
        }

        $this->view->setImagePosition(match (true) {
            !$this->hasIcon() => NSCellImagePosition::NO_IMAGE,
            $this->label === '' => NSCellImagePosition::IMAGE_ONLY,
            $this->iconPosition === IconPosition::ABOVE => NSCellImagePosition::IMAGE_ABOVE,
            $this->iconPosition === IconPosition::TRAILING => NSCellImagePosition::IMAGE_TRAILING,
            default => NSCellImagePosition::IMAGE_LEADING,
        });

        // Under an icon the title keeps to the button's bottom edge, so that those of a row are in one line.
        $this->view->setImageHugsTitle(!$this->isIconAbove());

        if ($this->isIconAbove()) {
            $this->showTitleUnderIcon();
        }
    }

    /**
     * AppKit draws a symbol at the button's font, so that is the icon's here and the title carries its own.
     * A title with no color of its own takes the button's tint, which over an icon is the icon's alone.
     */
    private function showTitleUnderIcon(): void
    {
        $attributes = [NSFontAttributeName => $this->titleFont()];

        if (!is_null($this->style()->color)) {
            $attributes[NSForegroundColorAttributeName] = $this->isEnabled() ? NSColor::labelColor() : NSColor::tertiaryLabelColor();
        }

        $this->view->setFont(NSFont::systemFontOfSizeWeight($this->iconSize(), NSFont::WEIGHT_REGULAR));
        $this->view->setAttributedTitle(NSAttributedString::initWithStringAttributes($this->label, $attributes));
    }

    private function hasIcon(): bool
    {
        return !is_null($this->symbol) || !is_null($this->icon);
    }

    private function isIconAbove(): bool
    {
        return $this->hasIcon() && $this->label !== '' && $this->iconPosition === IconPosition::ABOVE && $this->buttonStyle !== ButtonStyle::HELP;
    }

    private function titleFont(): NSFont
    {
        return $this->font ?? NSFont::systemFontOfSizeWeight(NSFont::systemFontSize(), NSFont::WEIGHT_REGULAR);
    }

    private function iconSize(): float
    {
        return $this->titleFont()->pointSize() * $this->iconScale;
    }
}
