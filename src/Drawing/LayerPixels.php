<?php

namespace Jovian\UIToolkits\Appkit\Drawing;

use NSRect;
use CALayer;
use CGImage;
use IOSurface;
use CGBlendMode;
use CGColorSpace;
use CGDataProvider;
use CGBitmapContext;
use CGInterpolationQuality;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceGeometry;

/**
 * Shows pixels as a layer's contents, for a canvas's view and a staged window's content view alike.
 *
 * The contents is an IOSurface, which Core Animation shows from its own memory: setting an image instead
 * has Core Animation upload all of it every frame, 13.5 ms for a 2048 x 1592 window on an M1 Pro
 * whatever changed. A layer is not told that a surface it already holds has changed (CALayer.h), so each
 * frame goes into a surface the window server is not using, from a ring of up to three, and that surface
 * is set as the contents; the one shown before is left alone until the window server is done with it.
 * A surface is brought up to date with the rectangles of every frame since it was last written, so the
 * rectangles a painter names are all that is copied, as a compositor does with a buffer's age.
 */
class LayerPixels
{
    /** As many surfaces as Core Animation may be reading at once, the one being written included. */
    private int $depth = 3;

    /** @var list<array{surface: IOSurface, context: CGBitmapContext, written: int}> */
    private array $ring = [];

    /** @var array<int, list<Rect>> the rectangles of each frame still owed to a surface; empty is all of it */
    private array $history = [];

    private int $frame = 0;

    /** @var array{int, int}|null the size the ring was made at */
    private ?array $size = null;

    private ?CGColorSpace $srgb = null;

    /**
     * Copies what the surface about to be shown lacks of the pixels into it, with the copy blend mode and
     * no interpolation so each pixel lands as it was painted, and sets it as the layer's contents. With no
     * rectangle, or at a new size, all of it is copied. Answers why nothing was shown, or null.
     */
    public function show(CALayer $layer, SurfaceGeometry $geometry, PixelMemory $pixels, Rect ...$changed): ?string
    {
        [$width, $height] = [$geometry->width, $geometry->height];
        $this->srgb ??= CGColorSpace::createWithName(kCGColorSpaceSRGB);
        $layout = kCGImageAlphaPremultipliedFirst | kCGBitmapByteOrder32Little;

        if ($this->size !== [$width, $height]) {
            [$this->ring, $this->history, $this->size] = [[], [], [$width, $height]];
        }

        $slot = $this->free($width, $height, $layout);
        $provider = CGDataProvider::createDirect($pixels->address, $pixels->pitch * $height);
        $frame = is_null($provider) ? null : CGImage::create($width, $height, 8, 32, $pixels->pitch, $this->srgb, $layout, $provider, null, false, kCGRenderingIntentDefault);

        $refusal = match (true) {
            is_null($slot) => "IOSurface made no {$width} x {$height} surface",
            is_null($frame) => 'Core Graphics made no image over the pixels',
            default => null,
        };

        if (is_null($refusal)) {
            $this->frame++;
            $this->history[$this->frame] = $changed;
            $entry = $this->ring[$slot];
            $owed = $this->owed($entry['written']);
            $entry['surface']->lockWithOptionsSeed(0, 0);
            $entry['context']->saveGState();
            $entry['context']->setBlendMode(CGBlendMode::COPY);
            $entry['context']->setInterpolationQuality(CGInterpolationQuality::NONE);

            if ($owed !== []) {
                // Core Graphics counts rows from the bottom; the rectangles count them from the top.
                $entry['context']->clipToRects(array_map(
                    static fn (Rect $rect): NSRect => new NSRect($rect->x, $height - $rect->y - $rect->height, $rect->width, $rect->height),
                    $owed,
                ), count($owed));
            }

            $entry['context']->drawImage(new NSRect(0, 0, $width, $height), $frame);
            $entry['context']->restoreGState();
            $entry['surface']->unlockWithOptionsSeed(0, 0);
            $this->ring[$slot]['written'] = $this->frame;
            $this->forget();
            $layer->setContentsScale($geometry->scale);
            $layer->setContents($entry['surface']);
        }

        return $refusal;
    }

    /**
     * Takes the pixels off the layer and lets the surfaces go.
     */
    public function release(?CALayer $layer): void
    {
        $layer?->setContents(null);
        [$this->ring, $this->history, $this->size, $this->frame] = [[], [], null, 0];
    }

    /**
     * A surface the window server is not reading: one already made, else a new one while the ring has
     * room, else the one written longest ago. Null when IOSurface makes none.
     */
    private function free(int $width, int $height, int $layout): ?int
    {
        $slot = null;

        foreach ($this->ring as $index => $entry) {
            if (is_null($slot) && !$entry['surface']->isInUse()) {
                $slot = $index;
            }
        }

        if (is_null($slot) && (count($this->ring) < $this->depth)) {
            // The length of a row is IOSurface's to choose: it aligns the rows, and the window server shows
            // nothing of a surface whose rows are not aligned.
            $surface = IOSurface::initWithProperties([
                IOSurfacePropertyKeyWidth => $width,
                IOSurfacePropertyKeyHeight => $height,
                IOSurfacePropertyKeyBytesPerElement => 4,
                IOSurfacePropertyKeyPixelFormat => unpack('N', 'BGRA')[1],
            ]);
            $context = $surface ? CGBitmapContext::create($surface->baseAddress(), $width, $height, 8, $surface->bytesPerRow(), $this->srgb, $layout) : null;

            if ($surface && $context) {
                $icc = $this->srgb->copyICCData();

                if ($icc) {
                    $surface->setAttachmentForKey($icc, kIOSurfaceColorSpace);
                }

                $this->ring[] = ['surface' => $surface, 'context' => $context, 'written' => 0];
                $slot = array_key_last($this->ring);
            }
        } elseif (is_null($slot)) {
            $written = array_column($this->ring, 'written');
            $slot = array_search(min($written), $written, true);
        }

        return $slot;
    }

    /**
     * The rectangles a surface last written at frame $written lacks, this frame's included; empty when it
     * lacks all of it: it was never written, or a frame since repainted all of it.
     *
     * @return list<Rect>
     */
    private function owed(int $written): array
    {
        $owed = [];
        $whole = $written == 0;

        for ($frame = $written + 1; !$whole && ($frame <= $this->frame); $frame++) {
            $rects = $this->history[$frame] ?? [];
            $whole = $rects === [];
            $owed = [...$owed, ...$rects];
        }

        return $whole ? [] : $owed;
    }

    /**
     * Drops the rectangles every surface already has.
     */
    private function forget(): void
    {
        $oldest = min(array_column($this->ring, 'written'));

        foreach (array_keys($this->history) as $frame) {
            if ($frame <= $oldest) {
                unset($this->history[$frame]);
            }
        }
    }
}
