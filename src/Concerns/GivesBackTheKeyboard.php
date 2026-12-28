<?php

namespace Jovian\UIToolkits\Appkit\Concerns;

use NSWindow;
use Closure;
use NSApplication;

/**
 * AppKit leaves the application with no key window as a sheet that was key goes, so the window it was on is
 * made key again.
 */
trait GivesBackTheKeyboard
{
    /**
     * @param NSWindow $over the window the sheet is on
     * @param Closure(): void $end what takes the sheet down
     */
    protected function endSheetOver(NSWindow $over, NSWindow $sheet, Closure $end): void
    {
        $key = $sheet->isKeyWindow() || !is_null($sheet->attachedSheet());
        $end();

        if ($key && NSApplication::sharedApplication()->isActive()) {
            $over->makeKeyWindow();
        }
    }
}
