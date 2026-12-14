<?php

namespace Jovian\UIToolkits\Appkit\Painting;

use CGPath;
use CTLine;
use CTFrame;
use NSRect;
use NSPoint;
use CGImage;
use CGContext;
use CGLineCap;
use CGLineJoin;
use CGGradient;
use CGBlendMode;
use CGColorSpace;
use CGDataProvider;
use CGBitmapContext;
use CGAffineTransform;
use CGTextDrawingMode;
use CGInterpolationQuality;
use Surface\Painting\PaintingAPI;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\StrokeCap;
use Surface\Contracts\Drawing\Commands\StrokeJoin;
use Surface\Contracts\Drawing\Commands\ImageFilter;

/**
 * Holds every ext-appkit Core Graphics call for CoreGraphicsPainter.
 */
class CoreGraphicsPaintingAPI extends PaintingAPI
{
    private ?CGColorSpace $srgb = null;

    public function available(): bool
    {
        return PHP_OS_FAMILY === 'Darwin' && extension_loaded('appkit');
    }

    public function colorSpace(): CGColorSpace
    {
        if (is_null($this->srgb)) {
            $this->srgb = CGColorSpace::createWithName(kCGColorSpaceSRGB);
        }

        return $this->srgb;
    }

    public function createBitmapContext(int $address, int $width, int $height, int $pitch): ?CGBitmapContext
    {
        $info = kCGImageAlphaPremultipliedFirst | kCGBitmapByteOrder32Little;

        return CGBitmapContext::create($address, $width, $height, 8, $pitch, $this->colorSpace(), $info);
    }

    public function contextData(CGBitmapContext $ctx): int
    {
        return $ctx->getData();
    }

    public function createImageFromAddress(int $address, int $width, int $height, int $pitch): ?CGImage
    {
        $provider = CGDataProvider::createDirect($address, $pitch * $height);

        if (is_null($provider)) {
            return null;
        }

        $info = kCGImageAlphaPremultipliedFirst | kCGBitmapByteOrder32Little;

        return CGImage::create(
            $width,
            $height,
            8,
            32,
            $pitch,
            $this->colorSpace(),
            $info,
            $provider,
            null,
            true,
            kCGRenderingIntentDefault,
        );
    }

    public function cropImage(CGImage $image, float $x, float $y, float $w, float $h): ?CGImage
    {
        return CGImage::createWithImageInRect($image, new NSRect($x, $y, $w, $h));
    }

    public function createPath(): CGPath
    {
        return CGPath::createMutable();
    }

    public function pathMoveTo(CGPath $path, float $x, float $y): void
    {
        $path->moveToPoint(null, $x, $y);
    }

    public function pathLineTo(CGPath $path, float $x, float $y): void
    {
        $path->addLineToPoint(null, $x, $y);
    }

    public function pathCubicTo(
        CGPath $path,
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        float $x,
        float $y,
    ): void {
        $path->addCurveToPoint(null, $x1, $y1, $x2, $y2, $x, $y);
    }

    public function pathClose(CGPath $path): void
    {
        $path->closeSubpath();
    }

    /**
     * @param list<array{offset: float, color: int}> $stops
     */
    public function createGradient(array $stops): CGGradient
    {
        $components = [];
        $locations = [];

        foreach ($stops as $stop) {
            $c = $stop['color'];
            $components[] = (($c >> 16) & 0xFF) / 255.0;
            $components[] = (($c >> 8) & 0xFF) / 255.0;
            $components[] = ($c & 0xFF) / 255.0;
            $components[] = (($c >> 24) & 0xFF) / 255.0;
            $locations[] = $stop['offset'];
        }

        return CGGradient::createWithColorComponents($this->colorSpace(), $components, $locations, count($stops));
    }

    public function save(CGContext $ctx): void
    {
        $ctx->saveGState();
    }

    public function restore(CGContext $ctx): void
    {
        $ctx->restoreGState();
    }

    public function clearRect(CGContext $ctx, float $x, float $y, float $w, float $h): void
    {
        $ctx->clearRect(new NSRect($x, $y, $w, $h));
    }

    public function clipToRect(CGContext $ctx, float $x, float $y, float $w, float $h): void
    {
        $ctx->clipToRect(new NSRect($x, $y, $w, $h));
    }

    /**
     * @param list<NSRect> $rects
     */
    public function clipToRects(CGContext $ctx, array $rects): void
    {
        $ctx->clipToRects($rects, count($rects));
    }

    public function clipPath(CGContext $ctx, CGPath $path, FillRule $rule): void
    {
        $ctx->addPath($path);

        if ($rule === FillRule::EVEN_ODD) {
            $ctx->eoClip();
        } else {
            $ctx->clip();
        }
    }

    public function clipToMask(CGContext $ctx, float $x, float $y, float $w, float $h, CGImage $mask): void
    {
        $ctx->clipToMask(new NSRect($x, $y, $w, $h), $mask);
    }

    public function translate(CGContext $ctx, float $tx, float $ty): void
    {
        $ctx->translateCTM($tx, $ty);
    }

    public function scale(CGContext $ctx, float $sx, float $sy): void
    {
        $ctx->scaleCTM($sx, $sy);
    }

    public function concatTransform(CGContext $ctx, Matrix $matrix): void
    {
        $ctx->concatCTM(new CGAffineTransform(
            $matrix->xx,
            $matrix->yx,
            $matrix->xy,
            $matrix->yy,
            $matrix->x0,
            $matrix->y0,
        ));
    }

    public function setAlpha(CGContext $ctx, float $alpha): void
    {
        $ctx->setAlpha($alpha);
    }

    public function setBlendMode(CGContext $ctx, BlendMode $blend): void
    {
        $ctx->setBlendMode(match ($blend) {
            BlendMode::NORMAL => CGBlendMode::NORMAL,
            BlendMode::MULTIPLY => CGBlendMode::MULTIPLY,
            BlendMode::SCREEN => CGBlendMode::SCREEN,
            BlendMode::OVERLAY => CGBlendMode::OVERLAY,
            BlendMode::DARKEN => CGBlendMode::DARKEN,
            BlendMode::LIGHTEN => CGBlendMode::LIGHTEN,
            BlendMode::COLOR_DODGE => CGBlendMode::COLOR_DODGE,
            BlendMode::COLOR_BURN => CGBlendMode::COLOR_BURN,
            BlendMode::HARD_LIGHT => CGBlendMode::HARD_LIGHT,
            BlendMode::SOFT_LIGHT => CGBlendMode::SOFT_LIGHT,
            BlendMode::DIFFERENCE => CGBlendMode::DIFFERENCE,
            BlendMode::EXCLUSION => CGBlendMode::EXCLUSION,
            BlendMode::ADD => CGBlendMode::PLUS_LIGHTER,
        });
    }

    public function setInterpolationQuality(CGContext $ctx, ImageFilter $filter): void
    {
        $ctx->setInterpolationQuality(
            $filter === ImageFilter::NEAREST ? CGInterpolationQuality::NONE : CGInterpolationQuality::HIGH,
        );
    }

    public function setFillColor(CGContext $ctx, int $argb): void
    {
        $ctx->setRGBFillColor(
            (($argb >> 16) & 0xFF) / 255.0,
            (($argb >> 8) & 0xFF) / 255.0,
            ($argb & 0xFF) / 255.0,
            (($argb >> 24) & 0xFF) / 255.0,
        );
    }

    public function setStrokeColor(CGContext $ctx, int $argb): void
    {
        $ctx->setRGBStrokeColor(
            (($argb >> 16) & 0xFF) / 255.0,
            (($argb >> 8) & 0xFF) / 255.0,
            ($argb & 0xFF) / 255.0,
            (($argb >> 24) & 0xFF) / 255.0,
        );
    }

    /**
     * @param list<float> $dashes
     */
    public function setStrokeOptions(
        CGContext $ctx,
        float $width,
        StrokeCap $cap,
        StrokeJoin $join,
        float $miter_limit,
        array $dashes,
        float $dash_offset,
    ): void {
        $ctx->setLineWidth($width);
        $ctx->setLineCap(match ($cap) {
            StrokeCap::BUTT => CGLineCap::BUTT,
            StrokeCap::ROUND => CGLineCap::ROUND,
            StrokeCap::SQUARE => CGLineCap::SQUARE,
        });
        $ctx->setLineJoin(match ($join) {
            StrokeJoin::MITER => CGLineJoin::MITER,
            StrokeJoin::ROUND => CGLineJoin::ROUND,
            StrokeJoin::BEVEL => CGLineJoin::BEVEL,
        });
        $ctx->setMiterLimit($miter_limit);
        $ctx->setLineDash($dash_offset, $dashes, count($dashes));
    }

    public function fillRect(CGContext $ctx, float $x, float $y, float $w, float $h): void
    {
        $ctx->fillRect(new NSRect($x, $y, $w, $h));
    }

    public function fillPath(CGContext $ctx, CGPath $path, FillRule $rule): void
    {
        $ctx->addPath($path);

        if ($rule === FillRule::EVEN_ODD) {
            $ctx->eoFillPath();
        } else {
            $ctx->fillPath();
        }
    }

    public function strokePath(CGContext $ctx, CGPath $path): void
    {
        $ctx->addPath($path);
        $ctx->strokePath();
    }

    public function replacePathWithStrokedPathAndClip(CGContext $ctx, CGPath $path): void
    {
        $ctx->addPath($path);
        $ctx->replacePathWithStrokedPath();
        $ctx->clip();
    }

    public function drawLinearGradient(CGContext $ctx, CGGradient $gradient, float $x0, float $y0, float $x1, float $y1): void
    {
        $ctx->drawLinearGradient(
            $gradient,
            new NSPoint($x0, $y0),
            new NSPoint($x1, $y1),
            kCGGradientDrawsBeforeStartLocation | kCGGradientDrawsAfterEndLocation,
        );
    }

    public function drawRadialGradient(
        CGContext $ctx,
        CGGradient $gradient,
        float $fx,
        float $fy,
        float $fr,
        float $cx,
        float $cy,
        float $r,
    ): void {
        $ctx->drawRadialGradient(
            $gradient,
            new NSPoint($fx, $fy),
            $fr,
            new NSPoint($cx, $cy),
            $r,
            kCGGradientDrawsBeforeStartLocation | kCGGradientDrawsAfterEndLocation,
        );
    }

    public function drawImage(CGContext $ctx, float $x, float $y, float $w, float $h, CGImage $image): void
    {
        $ctx->drawImage(new NSRect($x, $y, $w, $h), $image);
    }

    /**
     * Draws a Core Text line with its baseline starting at $x, $y in the painter's y-down space. In
     * CLIP mode the line draws nothing and clips what comes next to its glyphs.
     *
     * The glyphs are turned back upright by flipping the transform around the baseline, not by a
     * flipped text matrix: Core Graphics drops the glyph clip of a line drawn through a mirrored text
     * matrix. The flip is undone after the line, and the clip stays.
     */
    public function drawLine(CGContext $ctx, CTLine $line, float $x, float $y, bool $clip): void
    {
        $ctx->translateCTM($x, $y);
        $ctx->scaleCTM(1.0, -1.0);
        $ctx->setTextMatrix(new CGAffineTransform(1.0, 0.0, 0.0, 1.0, 0.0, 0.0));
        $ctx->setTextPosition(0.0, 0.0);
        $ctx->setTextDrawingMode($clip ? CGTextDrawingMode::CLIP : CGTextDrawingMode::FILL);
        $line->draw($ctx);
        $ctx->scaleCTM(1.0, -1.0);
        $ctx->translateCTM(-$x, -$y);
    }

    /**
     * Draws a Core Text frame $height tall with its box's top left at $x, $top in the painter's y-down
     * space. Core Text set the frame in a box y up from its bottom, so the box is flipped around its
     * bottom edge, as a line is flipped around its baseline. In CLIP mode the frame draws nothing and
     * clips what comes next to its glyphs.
     */
    public function drawFrame(CGContext $ctx, CTFrame $frame, float $x, float $top, float $height, bool $clip): void
    {
        $ctx->translateCTM($x, $top + $height);
        $ctx->scaleCTM(1.0, -1.0);
        $ctx->setTextMatrix(new CGAffineTransform(1.0, 0.0, 0.0, 1.0, 0.0, 0.0));
        $ctx->setTextDrawingMode($clip ? CGTextDrawingMode::CLIP : CGTextDrawingMode::FILL);
        $frame->draw($ctx);
        $ctx->scaleCTM(1.0, -1.0);
        $ctx->translateCTM(-$x, -($top + $height));
    }

    /**
     * Draws a pattern's image in the pattern's own space (y down, the pattern matrix already
     * applied) over the current clip: repeated, repeated as the mirrored tile for REFLECT, or once
     * with its edges stretched out to the edges of $pad, the box the clip covers in pattern pixels.
     */
    public function drawPattern(
        CGContext $ctx,
        CGImage $image,
        float $iw,
        float $ih,
        Spread $spread,
        ?CGImage $reflected,
        ?Rect $pad,
    ): void {
        if ($spread === Spread::REPEAT) {
            $this->drawTiledUpright($ctx, $image, $iw, $ih);
        } elseif ($spread === Spread::REFLECT && !is_null($reflected)) {
            $this->drawTiledUpright($ctx, $reflected, 2.0 * $iw, 2.0 * $ih);
        } else {
            $this->drawPadded($ctx, $image, $iw, $ih, $pad);
        }
    }

    /**
     * The image four times in a tile twice its size, mirrored across each axis: a REFLECT pattern is
     * this tile repeated.
     */
    public function reflectedTile(CGImage $image): ?CGImage
    {
        $iw = $image->getWidth();
        $ih = $image->getHeight();
        $ctx = $this->createBitmapContext(0, 2 * $iw, 2 * $ih, 2 * $iw * 4);

        if (is_null($ctx)) {
            return null;
        }

        $w = (float) $iw;
        $h = (float) $ih;
        $ctx->clearRect(new NSRect(0.0, 0.0, 2.0 * $w, 2.0 * $h));
        $ctx->setInterpolationQuality(CGInterpolationQuality::NONE);
        $down = new Matrix(1.0, 0.0, 0.0, -1.0, 0.0, 2.0 * $h);
        $quarters = [
            new Matrix(1.0, 0.0, 0.0, 1.0, 0.0, 0.0),
            new Matrix(-1.0, 0.0, 0.0, 1.0, 2.0 * $w, 0.0),
            new Matrix(1.0, 0.0, 0.0, -1.0, 0.0, 2.0 * $h),
            new Matrix(-1.0, 0.0, 0.0, -1.0, 2.0 * $w, 2.0 * $h),
        ];

        foreach ($quarters as $mirror) {
            $ctx->saveGState();
            $this->concatTransform($ctx, $down->multiply($mirror));
            $this->drawUpright($ctx, $image, new Rect(0.0, 0.0, $w, $h));
            $ctx->restoreGState();
        }

        $ctx->flush();

        return $ctx->createImage();
    }

    /**
     * Draws an image into a rectangle of a y-down space with its first row at the rectangle's top.
     */
    private function drawUpright(CGContext $ctx, CGImage $image, Rect $rect): void
    {
        $ctx->saveGState();
        $ctx->translateCTM(0.0, $rect->y * 2.0 + $rect->height);
        $ctx->scaleCTM(1.0, -1.0);
        $ctx->drawImage(new NSRect($rect->x, $rect->y, $rect->width, $rect->height), $image);
        $ctx->restoreGState();
    }

    /**
     * Tiles an image over the clip of a y-down space, each tile's first row at its top.
     */
    private function drawTiledUpright(CGContext $ctx, CGImage $image, float $w, float $h): void
    {
        $ctx->saveGState();
        $ctx->concatCTM(new CGAffineTransform(1.0, 0.0, 0.0, -1.0, 0.0, $h));
        $ctx->drawTiledImage(new NSRect(0.0, 0.0, $w, $h), $image);
        $ctx->restoreGState();
    }

    /**
     * The image once at the origin, with its edge rows, edge columns and corner pixels stretched out
     * to the edges of $pad.
     */
    private function drawPadded(CGContext $ctx, CGImage $image, float $iw, float $ih, ?Rect $pad): void
    {
        $this->drawUpright($ctx, $image, new Rect(0.0, 0.0, $iw, $ih));

        if (is_null($pad)) {
            return;
        }

        $left = min(0.0, floor($pad->x));
        $top = min(0.0, floor($pad->y));
        $right = max($iw, ceil($pad->x + $pad->width));
        $bottom = max($ih, ceil($pad->y + $pad->height));

        // [source x, y, w, h in the image] => [destination x, y, w, h in pattern space]
        $pieces = [
            [[0.0, 0.0, 1.0, $ih], [$left, 0.0, -$left, $ih]],
            [[$iw - 1.0, 0.0, 1.0, $ih], [$iw, 0.0, $right - $iw, $ih]],
            [[0.0, 0.0, $iw, 1.0], [0.0, $top, $iw, -$top]],
            [[0.0, $ih - 1.0, $iw, 1.0], [0.0, $ih, $iw, $bottom - $ih]],
            [[0.0, 0.0, 1.0, 1.0], [$left, $top, -$left, -$top]],
            [[$iw - 1.0, 0.0, 1.0, 1.0], [$iw, $top, $right - $iw, -$top]],
            [[0.0, $ih - 1.0, 1.0, 1.0], [$left, $ih, -$left, $bottom - $ih]],
            [[$iw - 1.0, $ih - 1.0, 1.0, 1.0], [$iw, $ih, $right - $iw, $bottom - $ih]],
        ];

        foreach ($pieces as [$from, $onto]) {
            if ($onto[2] <= 0.0 || $onto[3] <= 0.0) {
                continue;
            }

            $piece = $this->cropImage($image, ...$from);

            if (!is_null($piece)) {
                $this->drawUpright($ctx, $piece, new Rect(...$onto));
            }
        }
    }

    public function beginLayer(CGContext $ctx): void
    {
        $ctx->beginTransparencyLayer(null);
    }

    public function endLayer(CGContext $ctx): void
    {
        $ctx->endTransparencyLayer();
    }

    public function flush(CGContext $ctx): void
    {
        $ctx->flush();
    }
}
