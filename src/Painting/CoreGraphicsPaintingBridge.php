<?php

namespace Jovian\UIToolkits\Appkit\Painting;

use Surface\Fonts\FontsServiceProvider;
use Surface\Painting\PaintingLibraryConnectionBridge;
use Jovian\UIToolkits\Appkit\Providers\AppkitServiceProvider;
use Surface\Contracts\Painting\Painter as PainterContract;

class CoreGraphicsPaintingBridge extends PaintingLibraryConnectionBridge
{
    public function bringOnline(): bool
    {
        /** @var CoreGraphicsPaintingAPI $api */
        $api = $this->api;

        if (!$api->available()) {
            $this->logFailure('Core Graphics painting library is not available on this platform.');

            return false;
        }

        if ($this->occupied()) {
            return true;
        }

        return $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        if (!$this->occupied()) {
            return true;
        }

        if ($this->paintersPrepared()) {
            $this->logFailure('Core Graphics painting library refused to go offline: a painter still holds a target.');

            return false;
        }

        $this->occupy(false);

        return true;
    }

    /**
     * A Core Graphics painter sets each run it draws as a line through Core Text's font loading
     * driver, which this package's provider adds to the Fonts component's manager.
     */
    public static function paintingSideProviders(): array
    {
        return [FontsServiceProvider::class, AppkitServiceProvider::class];
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new CoreGraphicsPaintingAPI();
    }

    protected function factoryPainter(string $name): ?PainterContract
    {
        return new CoreGraphicsPainter($name, $this);
    }
}
