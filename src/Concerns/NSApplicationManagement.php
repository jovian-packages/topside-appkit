<?php

namespace Jovian\UIToolkits\Appkit\Concerns;

use NSApplication;

trait NSApplicationManagement
{
    protected ?NSApplication $application = null;

    public function application(): NSApplication
    {
        return $this->application ??= NSApplication::sharedApplication();
    }
}