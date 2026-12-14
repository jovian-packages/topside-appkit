<?php

namespace Jovian\UIToolkits\Appkit\Windowing;

use NSApplicationActivationPolicy;
use Voyager\Contracts\IOPools\LoopResource;
use Surface\Contracts\Toolkits\ToolkitWindowFactory;
use Surface\Windowing\WindowingLibraryConnectionBridge;

class AppkitWindowBridge extends WindowingLibraryConnectionBridge implements ToolkitWindowFactory
{
    protected NSApplicationActivationPolicy $app_activation_policy = NSApplicationActivationPolicy::PROHIBITED;

    public function bringOnline(): bool
    {
        if($this->occupied())
        {
            $results = true;
        }
        else
        {
            $first = $this->app_activation_policy == NSApplicationActivationPolicy::PROHIBITED;
            $this->app_activation_policy = $this->api->activationPolicy(NSApplicationActivationPolicy::REGULAR);
            if($first)
            {
                $this->api->finishLaunching();
            }

            $results = $this->occupy($this->app_activation_policy == NSApplicationActivationPolicy::REGULAR);

            if(!$results)
            {
                $this->logFailure('AppKit did not come online: the application did not take the regular activation policy.', [
                    'activation_policy' => $this->app_activation_policy->name,
                ]);
            }
        }

        return $results;

    }

    public function takeOffline(): bool
    {
        $results = false;
        if($this->windowsProvisioned())
        {
            $this->logFailure('AppKit did not go offline: a window is still staged or open.');
        }
        elseif($this->takenOffline())
        {
            $this->releaseSleeper();
            $this->occupy(false);
            $results = true;
        }
        else
        {
            $this->logFailure('AppKit did not go offline: the application kept its activation policy.');
        }

        return $results;
    }

    public function getEngine(): string
    {
        return 'appkit';
    }

    protected function factoryWindow(string $name): AppkitWindow
    {
        return new AppkitWindow($name, $this);
    }

    protected function makeResource(?int $descriptor): LoopResource
    {
        return new AppkitSleeper($this, $this->requireDescriptor($descriptor, 'AppKit'));
    }

    protected function commitLibrary(float $wait): void
    {
        $this->api->processEvents($wait);
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new AppkitWindowingAPI();
    }

    private function takenOffline(): bool
    {
        /** @var AppkitWindowingAPI $api */
        $api = $this->api;
        return ($api->activationPolicy() == NSApplicationActivationPolicy::PROHIBITED)
            || ($api->activationPolicy(NSApplicationActivationPolicy::PROHIBITED) == NSApplicationActivationPolicy::PROHIBITED)
        ;
    }


}