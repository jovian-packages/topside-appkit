<?php

namespace Jovian\UIToolkits\Appkit\Windowing;

use NSWindow;
use ObjCDelegate;
use Surface\Windowing\Window;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\HybridWindowState;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Windowing\StateMachines\StagedWindowState;
use Surface\Contracts\Windowing\StateMachines\WindowState;

class AppkitWindow extends Window implements MixedFunctionWindow
{
    protected ?NSWindow $window = null;

    protected ?ObjCDelegate $windowDelegate = null;

    public function toolkit(): string
    {
        return 'appkit';
    }

    public function nativeWindow(): ?NSWindow
    {
        return $this->status() === ProvisioningStatus::HYBRID ? $this->window : null;
    }

    public function stage(WindowOptions $options = new WindowOptions()): static
    {
        $this->provision($options, new StagedWindowState($this->drawingSurface()), 'stage');

        return $this;
    }

    public function open(WindowOptions $options = new WindowOptions()): bool
    {
        return $this->provision($options, new HybridWindowState(), 'open');
    }

    /**
     * Makes the library's window and shows it, which staging and opening both start with.
     *
     * @param WindowState $becomes the state the window takes when it is made
     * @param string $asked what was asked of the window, for the log when it is refused
     */
    private function provision(WindowOptions $options, WindowState $becomes, string $asked): bool
    {
        $results = false;
        $surface = $becomes->surface;
        $refusal = $this->refusal($options, $asked == 'open') ?? $this->api()->unsuited($surface);

        if($refusal)
        {
            $this->bridge->logFailure("AppKit did not {$asked} window [{$this->name}]: {$refusal}.");
        }
        else
        {
            $api = $this->api();
            $window = $api->createWindow($options, $surface);

            if($api->showWindow($window))
            {
                $this->window = $window;
                $this->title = $options->title;
                $this->windowDelegate = new ObjCDelegate('NSWindowDelegate');
                $this->windowDelegate->on('windowShouldClose:', function (): bool {
                    $this->closeRequested();

                    return false;
                });
                $this->window->setDelegate($this->windowDelegate);
                $results = $this->provisioned($becomes);

                if(!$results)
                {
                    $this->window->setDelegate(null);
                    $this->windowDelegate = null;
                    $api->closeWindow($window);
                    $this->window = null;
                }
            }
            else
            {
                $api->closeWindow($window);
                $this->bridge->logFailure("AppKit did not {$asked} window [{$this->name}]: it did not come on screen.");
            }
        }

        return $results;
    }

    public function close(): static
    {
        if($this->window)
        {
            $this->runBeforeClose();
            $this->window->setDelegate(null);
            $this->windowDelegate = null;

            if($this->api()->closeWindow($this->window))
            {
                $this->window = null;
                $this->unprovisioned();
            }
            else
            {
                $this->bridge->logFailure("AppKit did not close window [{$this->name}]: it is still on screen.");
            }
        }

        return $this;
    }

    protected function applyTitle(string $title): void
    {
        $this->window?->setTitle($title);
    }

    protected function readFocused(): bool
    {
        return $this->window?->isKeyWindow() ?? false;
    }

    protected function measure(): SurfaceGeometry
    {
        return $this->api()->measure($this->window);
    }

    /**
     * AppKit lends no pixel memory, so every surface is given the layer of the window's content view.
     */
    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        $handle = $this->api()->nativeHandle($this->window);

        return $handle ? new SurfaceBacking($handle) : null;
    }

    private function api(): AppkitWindowingAPI
    {
        /** @var AppkitWindowingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }
}
