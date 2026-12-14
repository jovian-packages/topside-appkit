<?php

namespace Jovian\UIToolkits\Appkit\Images;

use NSRect;
use NSImageRep;
use CGColorSpace;
use CGBitmapContext;
use NSBitmapImageRep;
use Surface\Images\ImagesAPI;

/**
 * Holds every ext-appkit call the image decoder makes.
 */
class AppkitImagesAPI extends ImagesAPI
{
    protected ?CGColorSpace $srgb = null;

    public function available(): bool
    {
        return PHP_OS_FAMILY === 'Darwin' && extension_loaded('appkit');
    }

    /**
     * The file read as a bitmap representation and drawn once into a bitmap context over memory Core
     * Graphics allocates, as premultiplied ARGB in the layout the Core Graphics painter reads images
     * in. Answers the context and the size, or null when the file is no bitmap or Core Graphics
     * refuses.
     *
     * @return array{context: CGBitmapContext, width: int, height: int}|null
     */
    public function render(string $path): ?array
    {
        $results = null;
        $rep = NSImageRep::imageRepWithContentsOfFile($path);
        $image = $rep instanceof NSBitmapImageRep ? $rep->CGImage() : null;

        if (!is_null($image)) {
            $width = $image->getWidth();
            $height = $image->getHeight();
            $context = CGBitmapContext::create(
                0,
                $width,
                $height,
                8,
                $width * 4,
                $this->colorSpace(),
                kCGImageAlphaPremultipliedFirst | kCGBitmapByteOrder32Little,
            );

            if (!is_null($context)) {
                $context->drawImage(new NSRect(0.0, 0.0, (float) $width, (float) $height), $image);
                $results = ['context' => $context, 'width' => $width, 'height' => $height];
            }
        }

        return $results;
    }

    public function address(CGBitmapContext $context): int
    {
        return $context->getData();
    }

    protected function colorSpace(): CGColorSpace
    {
        if (is_null($this->srgb)) {
            $this->srgb = CGColorSpace::createWithName(kCGColorSpaceSRGB);
        }

        return $this->srgb;
    }
}
