<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSImage;
use CALayer;
use CAAutoresizingMask;
use NSImageView;
use NSImageScaling;
use NSLayoutConstraintOrientation;
use Surface\Toolkits\UI\TKImage;
use Surface\Contracts\Toolkits\UI\ImageScaling;

/**
 * A picture in an NSImageView. FIT, STRETCH and NONE are the image view's own scalings. An image
 * view cannot crop, so FILL is drawn by a layer of the view's own size that holds the picture at
 * resizeAspectFill and masks what hangs over.
 */
class AppkitImage extends TKImage
{
    protected NSImageView $view;

    /** The layer FILL draws the picture in; null under every other scaling. */
    protected ?CALayer $cover = null;

    public function native(): NSImageView { return $this->view; }

    /**
     * The layer that draws the picture under FILL; null under every other scaling.
     */
    public function cover(): ?CALayer { return $this->cover; }

    protected function bootstrapNative(): void
    {
        $this->view = NSImageView::initWithFrame(new NSRect(0, 0, 64, 64));
        // An image view registers for drops though it is not editable and takes none, which would only keep
        // a drag over it from what is around it.
        $this->view->unregisterDraggedTypes();
        $this->present();
    }

    protected function applyFile(?string $file): void
    {
        $this->present();
    }

    protected function applyScaling(ImageScaling $scaling): void
    {
        $this->present();
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        $this->uncover();
        $this->view->removeFromSuperview();
    }

    /**
     * Puts the picture on screen under the scaling in hand. Under NONE the picture's own size is
     * the view's, held as firmly as any control's. Under every other scaling the layout decides
     * the frame, so the picture's size gives way to it.
     */
    private function present(): void
    {
        $image = (!is_null($this->file) && is_file($this->file)) ? NSImage::initWithContentsOfFile($this->file) : null;

        $resists = $this->scaling === ImageScaling::NONE ? 750.0 : 1.0;
        $this->view->setContentCompressionResistancePriorityForOrientation($resists, NSLayoutConstraintOrientation::HORIZONTAL);
        $this->view->setContentCompressionResistancePriorityForOrientation($resists, NSLayoutConstraintOrientation::VERTICAL);

        if ($this->scaling === ImageScaling::FILL) {
            $this->view->setImage(null);
            $this->coverWith($image);

            return;
        }

        $this->uncover();
        $this->view->setImageScaling(match ($this->scaling) {
            ImageScaling::STRETCH => NSImageScaling::AXES_INDEPENDENTLY,
            ImageScaling::NONE => NSImageScaling::NONE,
            default => NSImageScaling::PROPORTIONALLY_UP_OR_DOWN,
        });
        $this->view->setImage($image);
    }

    private function coverWith(?NSImage $image): void
    {
        if (is_null($this->cover)) {
            $this->view->setWantsLayer(true);
            $host = $this->view->layer();
            if (is_null($host)) {
                return;
            }

            $this->cover = CALayer::layer();
            $this->cover->setContentsGravity(kCAGravityResizeAspectFill);
            $this->cover->setMasksToBounds(true);
            $this->cover->setFrame($host->bounds());
            // The layer stays the size of the view.
            $this->cover->setAutoresizingMask(CAAutoresizingMask::WIDTH_SIZABLE->value | CAAutoresizingMask::HEIGHT_SIZABLE->value);
            $host->addSublayer($this->cover);
        }

        $this->cover->setContents($image);
    }

    private function uncover(): void
    {
        $this->cover?->setContents(null);
        $this->cover?->removeFromSuperlayer();
        $this->cover = null;
    }
}
