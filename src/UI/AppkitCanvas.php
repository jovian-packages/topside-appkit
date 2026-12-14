<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSView;
use Surface\Drawing\PixelSurface;
use Jovian\UIToolkits\Appkit\Drawing\LayerPixels;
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
 * Pixels a pixel surface is handed are shown as the layer's contents, through LayerPixels, as a
 * staged window shows them.
 */
class AppkitCanvas extends TKCanvas implements OutputsPixels
{
    protected NSView $view;

    /** Shows the pixels a pixel surface is handed as the layer's contents. */
    private LayerPixels $pixels;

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
        $this->pixels = new LayerPixels();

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
     * Shows the changed rectangles as the layer's contents; with no rectangle, or at a new size, all of
     * the pixels. What could not be shown is logged with its reason.
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        $geometry = $this->drawingSurface()?->geometry();
        $layer = $this->view->layer();
        $refusal = match (true) {
            is_null($geometry) => 'it hosts no surface',
            is_null($layer) => 'its view has no layer',
            default => $this->pixels->show($layer, $geometry, $pixels, ...$changed),
        };

        if ($refusal) {
            $this->logFailure("Canvas [{$this->path()}] showed no frame: {$refusal}.");
        }

        return is_null($refusal);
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
        $this->pixels->release($this->view->layer());
        $this->view->removeFromSuperview();
    }
}
