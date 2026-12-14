<?php

namespace Jovian\UIToolkits\Appkit\Fonts;

use Surface\Fonts\FontLoader;
use Surface\Fonts\LoadedFont;
use Surface\Contracts\Drawing\Commands\FontSource;

class CoreTextFontLoader extends FontLoader
{
    public function bringOnline(): bool
    {
        $results = $this->online();

        if (!$results) {
            /** @var CoreTextFontsAPI $api */
            $api = $this->api;

            if ($api->available()) {
                $results = $this->occupy(true);
            } else {
                $this->logFailure('Core Text font library is not available: ext-appkit is not loaded on macOS.');
            }
        }

        return $results;
    }

    public function takeOffline(): bool
    {
        $results = !$this->fontsLoaded();

        if ($results) {
            $this->occupy(false);
        } else {
            $this->logFailure('Core Text font library refused to go offline: a font is still open.');
        }

        return $results;
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new CoreTextFontsAPI();
    }

    protected function factoryFont(FontSource $source): ?LoadedFont
    {
        return new CoreTextLoadedFont($source, $this);
    }
}
