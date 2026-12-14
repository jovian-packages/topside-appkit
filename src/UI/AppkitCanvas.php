<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSView;
use CGImage;
use CGBlendMode;
use CGColorSpace;
use CGDataProvider;
use CGBitmapContext;
use CGInterpolationQuality;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Toolkits\UI\TKCanvas;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;

/**
 * A layer-backed view hosting a drawing surface. AppKit composites the layer with the rest of the
 * window, so the canvas is clipped by a scroll view and drawn over by what is above it, whatever draws
 * on it.
 *
 * Pixels a pixel surface is handed are shown as the layer's contents. The changed rectangles are
 * copied into a bitmap context the canvas owns, and an image of that context is set on the layer. An
 * image of a bitmap context is a copy that later drawing into the context does not change
 * (CGBitmapContext.h), and a layer is not told that an object it already holds has changed
 * (CALayer.h), so each frame is a new image and the pixels handed over are read only while it is made.
 */
class AppkitCanvas extends TKCanvas implements OutputsPixels
{
    protected NSView $view;

    /** The pixels last shown, in the layout the canvas states: premultiplied ARGB8888 in sRGB. */
    private ?CGBitmapContext $shown = null;

    /** @var array{int, int}|null the size $shown was made at */
    private ?array $shownSize = null;

    private ?CGColorSpace $srgb = null;

    public function native(): NSView
    {
        return $this->view;
    }

    /**
     * A view with no size of its own: its style sizes it. It is given its layer when it has a surface
     * to host.
     */
    protected function bootstrapNative(): void
    {
        $this->view = NSView::initWithFrame(new NSRect(0, 0, 0, 0));

        if ($this->hosted()) {
            $this->view->setWantsLayer(true);
        }
    }

    /**
     * A view's layer is the same whatever draws on it, so AppKit has no creation switch for a named
     * graphics API.
     */
    protected function unsuited(DrawingSurface $surface): ?string
    {
        return (($surface instanceof ShaderSurface) && !is_null($surface->api))
            ? "AppKit has no creation switch for [{$surface->api}]"
            : null;
    }

    protected function realized(): bool
    {
        return !is_null($this->view->window());
    }

    /**
     * The view's size in pixels and its window's pixels per point. A pixel surface is told the format the
     * canvas shows pixels in.
     */
    protected function measure(): SurfaceGeometry
    {
        $pixels = $this->view->convertRectToBacking($this->view->bounds());

        return new SurfaceGeometry(
            (int) round($pixels->width),
            (int) round($pixels->height),
            $this->view->window()?->backingScaleFactor() ?? 1.0,
            ($this->drawingSurface() ?? $this->hosted()) instanceof PixelSurface ? PixelFormat::ARGB8888 : null,
        );
    }

    /**
     * Copies the changed rectangles of the pixels into the canvas's own bitmap context, with the copy
     * blend mode and no interpolation so each pixel lands as it was painted, and sets an image of that
     * context as the layer's contents. With no rectangle, or at a new size, all of it is copied.
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        $geometry = $this->drawingSurface()?->geometry();
        $layer = $this->view->layer();

        if (is_null($geometry) || is_null($layer)) {
            return false;
        }

        [$width, $height] = [$geometry->width, $geometry->height];
        $this->srgb ??= CGColorSpace::createWithName(kCGColorSpaceSRGB);
        $layout = kCGImageAlphaPremultipliedFirst | kCGBitmapByteOrder32Little;

        if ($this->shownSize !== [$width, $height]) {
            $this->shown = CGBitmapContext::create(0, $width, $height, 8, $width * 4, $this->srgb, $layout);
            $this->shownSize = [$width, $height];
            $changed = [];
        }

        $provider = CGDataProvider::createDirect($pixels->address, $pixels->pitch * $height);
        $frame = is_null($provider) ? null : CGImage::create($width, $height, 8, 32, $pixels->pitch, $this->srgb, $layout, $provider, null, false, kCGRenderingIntentDefault);

        if (is_null($this->shown) || is_null($frame)) {
            return false;
        }

        $this->shown->saveGState();
        $this->shown->setBlendMode(CGBlendMode::COPY);
        $this->shown->setInterpolationQuality(CGInterpolationQuality::NONE);

        if ($changed !== []) {
            // Core Graphics counts rows from the bottom; the rectangles count them from the top.
            $this->shown->clipToRects(array_map(
                static fn (Rect $rect): NSRect => new NSRect($rect->x, $height - $rect->y - $rect->height, $rect->width, $rect->height),
                $changed,
            ), count($changed));
        }

        $this->shown->drawImage(new NSRect(0, 0, $width, $height), $frame);
        $this->shown->restoreGState();

        $image = $this->shown->createImage();

        if (is_null($image)) {
            return false;
        }

        $layer->setContentsScale($geometry->scale);
        $layer->setContents($image);

        return true;
    }

    /**
     * AppKit lends no pixel memory, so every surface is given the view's layer.
     */
    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        $layer = $this->view->layer();

        return $layer ? new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_LAYER, $layer->pointer())) : null;
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void {}

    protected function destroyNative(): void
    {
        $this->view->layer()?->setContents(null);
        $this->shown = null;
        $this->shownSize = null;
        $this->view->removeFromSuperview();
    }
}
