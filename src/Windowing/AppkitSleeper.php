<?php

namespace Jovian\UIToolkits\Appkit\Windowing;

use CFFileDescriptor;
use Surface\Windowing\LibrarySleeper;
use Surface\Contracts\Windowing\Exceptions\LoopResourceException;

class AppkitSleeper extends LibrarySleeper
{
    protected ?CFFileDescriptor $watch = null;

    protected function watch(): void
    {
        $this->watch ??= $this->api()->watchDescriptor($this->descriptor);

        if(is_null($this->watch))
        {
            throw LoopResourceException::descriptorUnwatchable('AppKit', $this->descriptor);
        }

        $this->api()->armDescriptorWatch($this->watch);
    }

    protected function unwatch(): void
    {
        if($this->watch)
        {
            $this->api()->unwatchDescriptor($this->watch);
            $this->watch = null;
        }
    }

    private function api(): AppkitWindowingAPI
    {
        /** @var AppkitWindowingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }
}
