<?php

namespace Jovian\UIToolkits\Appkit\Images;

use Surface\Images\DecodedImage;
use Surface\Images\ImagesLibraryConnectionBridge;

class AppkitImageBridge extends ImagesLibraryConnectionBridge
{
    public function bringOnline(): bool
    {
        /** @var AppkitImagesAPI $api */
        $api = $this->api;

        if (!$api->available()) {
            $this->logFailure('AppKit image library is not available on this platform.');

            return false;
        }

        return $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        if (!$this->occupied()) {
            return true;
        }

        if ($this->imagesLoaded()) {
            $this->logFailure('AppKit image library refused to go offline: an image still holds its pixels.');

            return false;
        }

        $this->occupy(false);

        return true;
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new AppkitImagesAPI();
    }

    protected function factoryImage(string $path): ?DecodedImage
    {
        return new AppkitDecodedImage($path, $this);
    }
}
