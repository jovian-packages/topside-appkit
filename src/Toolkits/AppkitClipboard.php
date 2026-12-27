<?php

namespace Jovian\UIToolkits\Appkit\Toolkits;

use NSPasteboard;
use AppKitException;
use Surface\Contracts\Toolkits\Clipboard;

/**
 * Text on a pasteboard. AppKit raises when it cannot reach the pasteboard server, which a person pressing
 * Copy or Paste can do nothing about: the copy failed, or there is no text.
 */
class AppkitClipboard implements Clipboard
{
    public function __construct(
        protected NSPasteboard $pasteboard,
    ) {}

    public function writeText(string $text): bool
    {
        try {
            $this->pasteboard->clearContents();

            return $this->pasteboard->setStringForType($text, NSPasteboardTypeString);
        } catch (AppKitException) {
            return false;
        }
    }

    public function readText(): ?string
    {
        try {
            return $this->pasteboard->stringForType(NSPasteboardTypeString);
        } catch (AppKitException) {
            return null;
        }
    }
}
