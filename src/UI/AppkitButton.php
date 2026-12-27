<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSSize;
use NSColor;
use NSImage;
use NSButton;
use ObjCTarget;
use NSBezelStyle;
use NSCellImagePosition;
use Surface\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;

class AppkitButton extends TKButton
{
    protected NSButton $view;

    protected ?ObjCTarget $target = null;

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
     * at the title's font.
     */
    protected function applyIcon(?string $symbol, ?string $file, IconPosition $position): void
    {
        $image = null;

        if (!is_null($file) && is_file($file)) {
            $image = NSImage::initWithContentsOfFile($file);
            $points = (float) (($this->style()->font?->size ?? 13) + 3);
            $image?->setSize(new NSSize($points, $points));
        } elseif (!is_null($symbol) && $symbol !== '') {
            $image = NSImage::imageWithSystemSymbolNameAccessibilityDescription($symbol, null);
        }

        $this->view->setImage($image);
        $this->placeImage();
    }

    /**
     * A key equivalent of Return makes the button its window's default, drawn in the accent color.
     */
    protected function applyRole(ButtonRole $role): void
    {
        $this->view->setKeyEquivalent(match ($role) {
            ButtonRole::NORMAL => '',
            ButtonRole::DEFAULT => "\r",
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
     * Where the image sits beside the title: alone when there is no title, on the side asked for
     * when there is, and nowhere when there is no image.
     */
    private function placeImage(): void
    {
        $shown = !is_null($this->symbol) || !is_null($this->icon);

        $this->view->setImagePosition(match (true) {
            !$shown => NSCellImagePosition::NO_IMAGE,
            $this->label === '' => NSCellImagePosition::IMAGE_ONLY,
            $this->iconPosition === IconPosition::TRAILING => NSCellImagePosition::IMAGE_TRAILING,
            default => NSCellImagePosition::IMAGE_LEADING,
        });
    }
}
