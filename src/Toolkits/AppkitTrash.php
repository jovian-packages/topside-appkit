<?php

namespace Jovian\UIToolkits\Appkit\Toolkits;

use NSURL;
use NSError;
use NSFileManager;
use AppKitException;
use Surface\Contracts\Toolkits\Trash;

/**
 * The user's Trash, through the file manager. What it takes can be put back from the Finder. A disk
 * with no Trash of its own, such as some network ones, refuses, and the file manager says so.
 */
class AppkitTrash implements Trash
{
    public function available(): bool
    {
        return true;
    }

    public function put(string $path): ?string
    {
        $resulting = null;
        $error = null;

        try {
            if (NSFileManager::defaultManager()->trashItemAtURLResultingItemURLError(NSURL::fileURLWithPath($path), $resulting, $error)) {
                return null;
            }
        } catch (AppKitException $raised) {
            return $raised->getMessage();
        }

        return $error instanceof NSError ? $error->localizedDescription() : 'It could not be moved to the Trash.';
    }
}
