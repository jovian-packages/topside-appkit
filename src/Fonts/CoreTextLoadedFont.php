<?php

namespace Jovian\UIToolkits\Appkit\Fonts;

use CTFontDescriptor;
use Surface\Fonts\LoadedFont;

/**
 * A font face read by Core Text. Its handle is the CTFontDescriptor a Core Text font is made from.
 */
class CoreTextLoadedFont extends LoadedFont
{
    protected function open(): ?CTFontDescriptor
    {
        /** @var CoreTextFontsAPI $api */
        $api = $this->loader->api();

        return $api->createDescriptor($this->source->file, $this->source->face_index, $this->source->instance);
    }

    /**
     * Core Foundation frees the descriptor with its last reference, which is this handle.
     */
    protected function close(): void
    {
        $this->native = null;
    }
}
