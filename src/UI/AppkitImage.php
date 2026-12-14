<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSImage;
use NSImageView;
use Surface\Toolkits\UI\TKImage;

class AppkitImage extends TKImage
{
    protected NSImageView $view;

    public function native(): NSImageView { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSImageView::initWithFrame(new NSRect(0, 0, 64, 64));
        $this->applyFile($this->file);
    }

    protected function applyFile(?string $file): void
    {
        $image = (!is_null($file) && is_file($file)) ? NSImage::initWithContentsOfFile($file) : null;
        $this->view->setImage($image);
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }
    protected function destroyNative(): void { $this->view->removeFromSuperview(); }
}
