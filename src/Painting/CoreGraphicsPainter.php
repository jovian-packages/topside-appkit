<?php

namespace Jovian\UIToolkits\Appkit\Painting;

use NSRect;
use CGImage;
use WeakMap;
use CGBitmapContext;
use Surface\Painting\Painter;
use Surface\Contracts\Fonts\SetParagraph;
use Jovian\UIToolkits\Appkit\Fonts\CoreTextLines;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Source;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;

class CoreGraphicsPainter extends Painter
{
    private ?CGBitmapContext $ctx = null;

    /**
     * Each pattern image's REFLECT tile: the image mirrored four times.
     *
     * @var WeakMap<Image, CGImage>
     */
    private WeakMap $reflected;

    private CoreTextLines $lines;

    public function __construct(string $name, CoreGraphicsPaintingBridge $bridge)
    {
        $this->reflected = new WeakMap();
        $this->lines = new CoreTextLines();
        parent::__construct($name, $bridge);
    }

    protected function resetCaches(): void
    {
        parent::resetCaches();
        $this->reflected = new WeakMap();
    }

    private function api(): CoreGraphicsPaintingAPI
    {
        /** @var CoreGraphicsPaintingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }

    protected function supportedImageFormats(): array
    {
        return [PixelFormat::ARGB8888];
    }

    protected function allocateTarget(SurfaceGeometry $geometry, ?PixelMemory $into): ?PixelMemory
    {
        $api = $this->api();
        $pitch = !is_null($into) ? $into->pitch : ($geometry->width * 4);
        $addr = !is_null($into) ? $into->address : 0;

        $ctx = $api->createBitmapContext($addr, $geometry->width, $geometry->height, $pitch);

        if (is_null($ctx)) {
            return null;
        }

        $data = $api->contextData($ctx);

        if ($data === 0) {
            return null;
        }

        $this->ctx = $ctx;

        return new PixelMemory($data, $pitch);
    }

    protected function releasePreviousTarget(): void
    {
        // CFType wrappers release automatically when overwritten.
    }

    protected function freeTarget(): void
    {
        $this->ctx = null;
    }

    protected function beginFrame(Matrix $base, array $changed_points, array $changed_pixels): bool
    {
        $api = $this->api();
        $geometry = $this->geometry();
        $h = (float) $geometry->height;
        $w = (float) $geometry->width;

        $api->save($this->ctx);

        if (empty($changed_points)) {
            $api->clearRect($this->ctx, 0.0, 0.0, $w, $h);
        } else {
            $cg_rects = [];

            foreach ($changed_pixels as $rect) {
                // Convert top-down pixel rect to Core Graphics's bottom-up bitmap coordinates.
                $cg_y = $h - $rect->y - $rect->height;
                $api->clearRect($this->ctx, $rect->x, $cg_y, $rect->width, $rect->height);
                $cg_rects[] = new NSRect($rect->x, $cg_y, $rect->width, $rect->height);
            }

            if (!empty($cg_rects)) {
                $api->clipToRects($this->ctx, $cg_rects);
            }
        }

        // Flip to top-down user space, then apply the geometry's base transform.
        $api->translate($this->ctx, 0.0, $h);
        $api->scale($this->ctx, 1.0, -1.0);
        $api->concatTransform($this->ctx, $base);

        return true;
    }

    protected function endFrame(): bool
    {
        $api = $this->api();
        $api->flush($this->ctx);
        $api->restore($this->ctx);

        return true;
    }

    protected function pathBegin(): mixed
    {
        return $this->api()->createPath();
    }

    protected function pathMoveTo(mixed $builder, float $x, float $y): void
    {
        $this->api()->pathMoveTo($builder, $x, $y);
    }

    protected function pathLineTo(mixed $builder, float $x, float $y): void
    {
        $this->api()->pathLineTo($builder, $x, $y);
    }

    protected function pathCubicTo(
        mixed $builder,
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        float $x,
        float $y,
    ): void {
        $this->api()->pathCubicTo($builder, $x1, $y1, $x2, $y2, $x, $y);
    }

    protected function pathClose(mixed $builder): void
    {
        $this->api()->pathClose($builder);
    }

    protected function pathFinish(mixed $builder): mixed
    {
        return $builder;
    }

    protected function buildSource(Source $source): mixed
    {
        $api = $this->api();

        if ($source instanceof LinearGradient) {
            $stops = array_map(fn($s) => ['offset' => $s->offset, 'color' => $s->color], $source->stops);

            return [
                'kind' => 'linear',
                'gradient' => $api->createGradient($stops),
                'x0' => $source->x0,
                'y0' => $source->y0,
                'x1' => $source->x1,
                'y1' => $source->y1,
            ];
        }

        if ($source instanceof RadialGradient) {
            $stops = array_map(fn($s) => ['offset' => $s->offset, 'color' => $s->color], $source->stops);

            return [
                'kind' => 'radial',
                'gradient' => $api->createGradient($stops),
                'cx' => $source->cx,
                'cy' => $source->cy,
                'radius' => $source->radius,
                'fx' => $source->fx,
                'fy' => $source->fy,
                'focal_radius' => $source->focal_radius,
            ];
        }

        if ($source instanceof ImagePattern) {
            $cg_image = $this->resolveImage($source->image);

            if (is_null($cg_image)) {
                return 0x00000000;
            }

            return [
                'kind' => 'pattern',
                'image' => $cg_image,
                'width' => (float) $source->image->width(),
                'height' => (float) $source->image->height(),
                'matrix' => $source->matrix,
                'filter' => $source->filter,
                'spread' => $source->spread,
                'source_image' => $source->image,
            ];
        }

        return 0x00000000;
    }

    protected function buildImage(Image $image): mixed
    {
        $memory = $image->memory();

        return $this->api()->createImageFromAddress(
            $memory->address,
            $image->width(),
            $image->height(),
            $memory->pitch,
        );
    }

    /**
     * Core Graphics draws text through Core Text, which sets the runs this painter draws.
     */
    protected function glyphLibrary(): string
    {
        return 'coretext';
    }

    /**
     * A run Core Text set is its text, set again as a Core Text line in its font, and a paragraph is
     * set again as a Core Text frame of its width; a run given as an outline is filled as a path.
     */
    protected function buildGlyphRun(GlyphRun $run): mixed
    {
        if (is_null($run->library())) {
            return ['kind' => 'outline', 'path' => $this->resolvePath($run->outline())];
        }

        $results = ['kind' => 'none'];
        $text = $run->text();

        if ($run->count() > 0 && !is_null($text)) {
            $set = $run instanceof SetParagraph
                ? $this->lines->paragraph($text, $run->font(), $run->size(), $run->width(), $run->align())
                : $this->lines->line($text, $run->font(), $run->size());

            if (is_null($set)) {
                $this->bridge->logFailure(
                    "Painter [{$this->name}] did not draw a glyph run: Core Text refused it in font [{$run->font()->file}].",
                );
            } elseif (is_array($set)) {
                $results = ['kind' => 'frame', 'frame' => $set['frame'], 'height' => $set['height'], 'ascent' => $set['ascent']];
            } else {
                $results = ['kind' => 'line', 'line' => $set];
            }
        }

        return $results;
    }

    /**
     * Paints the whole clip whatever the transform. A colour fills the target's pixel rectangle
     * with the current transform undone, leaving only the frame's flip; a gradient or pattern is
     * drawn in user space over the whole clip, as Core Graphics draws one inside a clip.
     */
    protected function drawPaint(mixed $source, BlendMode $blend): void
    {
        $api = $this->api();
        $api->save($this->ctx);
        $api->setBlendMode($this->ctx, $blend);

        if (is_int($source)) {
            $geometry = $this->geometry();
            $undo = $this->trackedTransform()->inverse();

            if (!is_null($undo)) {
                $api->concatTransform($this->ctx, $undo);
            }

            $api->setFillColor($this->ctx, $source);
            $api->fillRect($this->ctx, 0.0, 0.0, (float) $geometry->width, (float) $geometry->height);
        } else {
            $this->fillClippedWithSource($source);
        }

        $api->restore($this->ctx);
    }

    protected function drawFillRect(
        float $x,
        float $y,
        float $width,
        float $height,
        mixed $source,
        BlendMode $blend,
    ): void {
        $api = $this->api();
        $api->save($this->ctx);
        $api->setBlendMode($this->ctx, $blend);

        if (is_int($source)) {
            $api->setFillColor($this->ctx, $source);
            $api->fillRect($this->ctx, $x, $y, $width, $height);
        } else {
            $api->clipToRect($this->ctx, $x, $y, $width, $height);
            $this->fillClippedWithSource($source);
        }

        $api->restore($this->ctx);
    }

    protected function drawFill(mixed $path, mixed $source, FillRule $rule, BlendMode $blend): void
    {
        $api = $this->api();
        $api->save($this->ctx);
        $api->setBlendMode($this->ctx, $blend);

        if (is_int($source)) {
            $api->setFillColor($this->ctx, $source);
            $api->fillPath($this->ctx, $path, $rule);
        } else {
            $api->clipPath($this->ctx, $path, $rule);
            $this->fillClippedWithSource($source);
        }

        $api->restore($this->ctx);
    }

    protected function drawStroke(mixed $path, mixed $stroke, mixed $source, BlendMode $blend): void
    {
        /** @var Stroke $stroke */
        $api = $this->api();
        $api->save($this->ctx);
        $api->setBlendMode($this->ctx, $blend);
        $api->setStrokeOptions(
            $this->ctx,
            $stroke->width,
            $stroke->cap,
            $stroke->join,
            $stroke->miter_limit,
            $stroke->dashes,
            $stroke->dash_offset,
        );

        if (is_int($source)) {
            $api->setStrokeColor($this->ctx, $source);
            $api->strokePath($this->ctx, $path);
        } else {
            $api->replacePathWithStrokedPathAndClip($this->ctx, $path);
            $this->fillClippedWithSource($source);
        }

        $api->restore($this->ctx);
    }

    /**
     * A Core Text line or frame draws in a colour as the context's fill colour, or clips to its glyphs
     * for a gradient or pattern to fill, its first baseline at $x, $y; an outline is filled, or clipped to, as a path.
     */
    protected function drawGlyphs(mixed $run, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $api = $this->api();

        if ($run['kind'] === 'line' || $run['kind'] === 'frame') {
            $api->save($this->ctx);
            $api->setBlendMode($this->ctx, $blend);
            $clip = !is_int($source);

            if (!$clip) {
                $api->setFillColor($this->ctx, $source);
            }

            if ($run['kind'] === 'line') {
                $api->drawLine($this->ctx, $run['line'], $x, $y, $clip);
            } else {
                $api->drawFrame($this->ctx, $run['frame'], $x, $y - $run['ascent'], $run['height'], $clip);
            }

            if ($clip) {
                $this->fillClippedWithSource($source);
            }

            $api->restore($this->ctx);
        } elseif ($run['kind'] === 'outline') {
            $api->save($this->ctx);
            $api->translate($this->ctx, $x, $y);
            $api->setBlendMode($this->ctx, $blend);

            if (is_int($source)) {
                $api->setFillColor($this->ctx, $source);
                $api->fillPath($this->ctx, $run['path'], FillRule::NON_ZERO);
            } else {
                $api->clipPath($this->ctx, $run['path'], FillRule::NON_ZERO);
                $this->fillClippedWithSource($source, new Matrix(1.0, 0.0, 0.0, 1.0, $x, $y));
            }

            $api->restore($this->ctx);
        }
    }

    protected function drawImageNative(
        mixed $image,
        Rect $from,
        Rect $onto,
        float $opacity,
        ImageFilter $filter,
        BlendMode $blend,
    ): void {
        /** @var CGImage $image */
        $api = $this->api();
        $draw_img = $image;

        if (
            $from->x != 0.0
            || $from->y != 0.0
            || (int) $from->width !== $image->getWidth()
            || (int) $from->height !== $image->getHeight()
        ) {
            $cropped = $api->cropImage($image, $from->x, $from->y, $from->width, $from->height);

            if (is_null($cropped)) {
                return;
            }

            $draw_img = $cropped;
        }

        $api->save($this->ctx);
        $api->setBlendMode($this->ctx, $blend);
        $api->setAlpha($this->ctx, $opacity);
        $api->setInterpolationQuality($this->ctx, $filter);
        // Flip locally around $onto so row 0 of CGImage maps to top edge $onto->y.
        $api->translate($this->ctx, 0.0, $onto->y * 2.0 + $onto->height);
        $api->scale($this->ctx, 1.0, -1.0);
        $api->drawImage($this->ctx, $onto->x, $onto->y, $onto->width, $onto->height, $draw_img);
        $api->restore($this->ctx);
    }

    protected function drawMask(mixed $mask, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        /** @var CGImage $mask */
        $api = $this->api();
        $w = (float) $mask->getWidth();
        $h = (float) $mask->getHeight();

        $api->save($this->ctx);
        $api->setBlendMode($this->ctx, $blend);
        $api->save($this->ctx);
        $api->translate($this->ctx, 0.0, $y * 2.0 + $h);
        $api->scale($this->ctx, 1.0, -1.0);
        $api->clipToMask($this->ctx, $x, $y, $w, $h, $mask);
        $api->translate($this->ctx, 0.0, $y * 2.0 + $h);
        $api->scale($this->ctx, 1.0, -1.0);

        if (is_int($source)) {
            $api->setFillColor($this->ctx, $source);
            $api->fillRect($this->ctx, $x, $y, $w, $h);
        } else {
            $this->fillClippedWithSource($source);
        }

        $api->restore($this->ctx);
        $api->restore($this->ctx);
    }

    protected function drawSave(): void
    {
        $this->api()->save($this->ctx);
    }

    protected function drawRestore(): void
    {
        $this->api()->restore($this->ctx);
    }

    protected function drawTransform(Matrix $matrix): void
    {
        $this->api()->concatTransform($this->ctx, $matrix);
    }

    /**
     * Core Graphics clips a rectangle in user space, so a turned rectangle stays turned.
     */
    protected function clipsRotatedRects(): bool
    {
        return true;
    }

    /**
     * Core Graphics gradients have no spread mode: REPEAT and REFLECT reach this painter laid out
     * as PAD gradients over the clip.
     *
     * @return list<Spread>
     */
    protected function gradientSpreads(): array
    {
        return [Spread::PAD];
    }

    protected function drawClipRect(float $x, float $y, float $width, float $height): void
    {
        $this->api()->clipToRect($this->ctx, $x, $y, $width, $height);
    }

    protected function drawClipPath(mixed $path, FillRule $rule): void
    {
        $this->api()->clipPath($this->ctx, $path, $rule);
    }

    protected function drawBeginLayer(float $opacity, BlendMode $blend): void
    {
        $api = $this->api();
        $api->save($this->ctx);
        $api->setAlpha($this->ctx, $opacity);
        $api->setBlendMode($this->ctx, $blend);
        $api->beginLayer($this->ctx);
    }

    protected function drawEndLayer(): void
    {
        $api = $this->api();
        $api->endLayer($this->ctx);
        $api->restore($this->ctx);
    }

    /**
     * Fills the current clip with a gradient or pattern in user space. $inner is any transform the
     * draw applied after the tracked one (a glyph run's offset), so a padded pattern's box is found
     * in the space the pattern is drawn in.
     *
     * @param array<string, mixed> $source
     */
    private function fillClippedWithSource(array $source, ?Matrix $inner = null): void
    {
        $api = $this->api();

        if ($source['kind'] === 'linear') {
            $api->drawLinearGradient(
                $this->ctx,
                $source['gradient'],
                $source['x0'],
                $source['y0'],
                $source['x1'],
                $source['y1'],
            );

            return;
        }

        if ($source['kind'] === 'radial') {
            $api->drawRadialGradient(
                $this->ctx,
                $source['gradient'],
                $source['fx'],
                $source['fy'],
                $source['focal_radius'],
                $source['cx'],
                $source['cy'],
                $source['radius'],
            );

            return;
        }

        if ($source['kind'] === 'pattern') {
            $api->save($this->ctx);
            $api->setInterpolationQuality($this->ctx, $source['filter']);
            $api->concatTransform($this->ctx, $source['matrix']);
            $api->drawPattern(
                $this->ctx,
                $source['image'],
                $source['width'],
                $source['height'],
                $source['spread'],
                $source['spread'] === Spread::REFLECT ? $this->reflectedTile($source['source_image'], $source['image']) : null,
                $source['spread'] === Spread::PAD ? $this->padBox($source['matrix'], $inner) : null,
            );
            $api->restore($this->ctx);
        }
    }

    private function reflectedTile(Image $image, CGImage $native): ?CGImage
    {
        if (!isset($this->reflected[$image])) {
            $tile = $this->api()->reflectedTile($native);

            if (is_null($tile)) {
                return null;
            }

            $this->reflected[$image] = $tile;
        }

        return $this->reflected[$image];
    }

    /**
     * The clip mapped back into a pattern's own pixels: the box a padded pattern covers.
     */
    private function padBox(Matrix $pattern_matrix, ?Matrix $inner): ?Rect
    {
        $inverse = $this->trackedTransform()
            ->multiply($inner ?? Matrix::identity())
            ->multiply($pattern_matrix)
            ->inverse();

        return is_null($inverse) ? null : $this->mapRect($this->trackedClipBounds(), $inverse);
    }
}
