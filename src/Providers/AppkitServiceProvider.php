<?php

namespace Jovian\UIToolkits\Appkit\Providers;

use ReflectionException;
use Surface\Input\InputManager;
use Jovian\UIToolkits\Appkit\Input\AppkitInput;
use Surface\Fonts\FontLoadingManager;
use Surface\Fonts\TextSettingManager;
use Voyager\Contracts\Core\FrameworkCore;
use Jovian\UIToolkits\Appkit\Fonts\CoreTextText;
use Jovian\UIToolkits\Appkit\Fonts\CoreTextFontLoader;
use Voyager\NutsAndBolts\ServiceProvider;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Images\AppkitImageBridge;
use Jovian\UIToolkits\Appkit\Painting\CoreGraphicsPaintingBridge;

class AppkitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigs();
        $this->registerSingletons();
        $this->registerFontLoader();
        $this->registerTextSetter();
        $this->registerInput();
    }

    public function boot(): void
    {
        $this->publishConfigs();
    }

    protected function configs(): array
    {
        $dir = dirname(__DIR__, 2).'/config';

        return array_map(fn($path) => "{$dir}/{$path}.php",
            [
                'windowing.libraries.appkit' => 'appkit',
                'ui-toolkits.libraries.appkit' => 'appkit',
                'window-stages.libraries.appkit' => 'appkit',
                'painting.libraries.core-graphics' => 'core-graphics',
            ]
        );
    }

    protected function mergeConfigs(): void
    {
        foreach ($this->configs() as $key => $path) {
            $this->mergeConfigFrom($path, $key);
        }
    }

    protected function publishConfigs(): void
    {
        $published = [];
        foreach ($this->configs() as $key => $path) {

            $published[$path] = $this->app->configPath("{$key}.php");
        }

        $this->publishes($published, 'surface-config');
    }

    /**
     * @throws ReflectionException
     */
    protected function registerSingletons(): void
    {
        $this->app->registerSingleton(AppkitWindowBridge::class, fn(FrameworkCore $app) => new AppkitWindowBridge($app));
        $this->app->alias(AppkitWindowBridge::class, 'window-bridge:appkit');

        $this->app->registerSingleton(AppkitToolkitBridge::class, fn(FrameworkCore $app) => new AppkitToolkitBridge($app));
        $this->app->alias(AppkitToolkitBridge::class, 'toolkit-bridge:appkit');

        $this->app->registerSingleton(CoreGraphicsPaintingBridge::class, fn(FrameworkCore $app) => new CoreGraphicsPaintingBridge($app));
        $this->app->alias(CoreGraphicsPaintingBridge::class, 'painting-bridge:core-graphics');

        $this->app->registerSingleton(AppkitImageBridge::class, fn(FrameworkCore $app) => new AppkitImageBridge($app));
        $this->app->alias(AppkitImageBridge::class, 'image-bridge:appkit');
    }

    /**
     * Adds Core Text's font loading driver to topside's manager, for the code that sets and draws
     * text with Core Text to ask for by name.
     */
    protected function registerFontLoader(): void
    {
        $this->callAfterResolving(
            FontLoadingManager::class,
            fn(FontLoadingManager $loaders) => $loaders->extend(
                'coretext',
                fn(FrameworkCore $app) => new CoreTextFontLoader($app),
            ),
        );
    }

    /**
     * Adds Core Text's text setting driver to topside's manager under the Core Graphics painting
     * bridge's name, so an app that paints with Core Graphics sets its text with Core Text.
     */
    protected function registerTextSetter(): void
    {
        $this->callAfterResolving(
            TextSettingManager::class,
            fn(TextSettingManager $setters) => $setters->extend(
                'core-graphics',
                fn(FrameworkCore $app) => new CoreTextText($app),
            ),
        );
    }

    /**
     * Adds AppKit's input driver to topside's manager, for the keys and mouse of AppKit's windows, staged
     * or holding widgets, and for game controllers.
     */
    protected function registerInput(): void
    {
        $this->callAfterResolving(
            InputManager::class,
            fn(InputManager $drivers) => $drivers->extend(
                'appkit',
                fn(FrameworkCore $app) => new AppkitInput($app->make(AppkitWindowBridge::class)),
            ),
        );
    }
}
