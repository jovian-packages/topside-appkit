<?php

namespace Jovian\UIToolkits\Appkit\Windowing;

use NSMenu;
use NSMenuItem;
use ObjCDelegate;
use NSApplicationTerminateReply;
use NSApplicationActivationPolicy;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Voyager\IOPools\EventLoop;
use Voyager\Contracts\IOPools\LoopResource;
use Voyager\Contracts\IOPools\IOPoolsException;
use Surface\Contracts\Toolkits\ToolkitWindowFactory;
use Surface\Windowing\WindowingLibraryConnectionBridge;
use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Windowing\ListsDisplays;

class AppkitWindowBridge extends WindowingLibraryConnectionBridge implements ToolkitWindowFactory, ListsDisplays
{
    /**
     * @return list<Display> every display AppKit lists, the main one first
     */
    public function displays(): array
    {
        return $this->online() ? $this->api->displays() : [];
    }

    public function displayOf(NativeWindow $window): ?Display
    {
        return ($window instanceof AppkitWindow) ? $window->display() : null;
    }

    protected NSApplicationActivationPolicy $app_activation_policy = NSApplicationActivationPolicy::PROHIBITED;

    /**
     * The application's delegate while the bridge is online and the application had none: it turns a
     * request to terminate into a close request on every window.
     */
    protected ?ObjCDelegate $terminateDelegate = null;

    /** The main menu made for a staged window when the application had none. */
    protected ?NSMenu $quitMenu = null;

    /**
     * The address of the main menu AppKit puts in place itself as the application finishes launching,
     * one application item with nothing in it, when the application had no menu of its own.
     */
    protected int $launchMenu = 0;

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
                $hadMenu = !is_null($this->application()->mainMenu());
                $this->api->finishLaunching();
                $this->launchMenu = $hadMenu ? 0 : ($this->application()->mainMenu()?->pointer() ?? 0);
            }

            $results = $this->occupy($this->app_activation_policy == NSApplicationActivationPolicy::REGULAR);

            if($results)
            {
                $this->answerTerminate();
                $this->api->whileTracking(fn() => $this->turnLoop());
            }
            else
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
            $this->api->stopTracking();
            $this->releaseQuitHandling();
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

    /**
     * Gives an application with no main menu of its own one whose only item quits it, as GLFW does for
     * its windows: Cmd+Q sends terminate:, which the bridge turns into close requests. The
     * empty menu AppKit puts in place at launch is not the application's own; a toolkit's menu bar is,
     * and is left as it is.
     */
    public function provideQuitMenu(): void
    {
        $application = $this->application();
        $current = $application->mainMenu()?->pointer() ?? 0;

        if(($current == 0) || ($current == $this->launchMenu))
        {
            $name = (string) ($this->app->get('config')['app.name'] ?? 'Application');
            $quit = NSMenu::initWithTitle($name);
            $quit->addItem(NSMenuItem::initWithTitleActionKeyEquivalent("Quit {$name}", 'terminate:', 'q'));
            $item = NSMenuItem::initWithTitleActionKeyEquivalent($name, null, '');
            $item->setSubmenu($quit);
            $this->quitMenu = NSMenu::initWithTitle('MainMenu');
            $this->quitMenu->addItem($item);
            $application->setMainMenu($this->quitMenu);
        }
    }

    public function getEngine(): string
    {
        return 'appkit';
    }

    /**
     * One whole turn of the application's event loop, made while AppKit tracks the mouse and holds the
     * thread: what is due is fired and what waits is resumed, then the mail the turn gathered is handed
     * off, as the loop's own turns do, so a view hears what a dragged slider reports while it is dragged.
     * With no loop, or one that is stopping, nothing is turned.
     *
     * @return float|null the seconds until the loop next has something due; null for nothing due
     */
    private function turnLoop(): ?float
    {
        $loop = $this->app->has('event-loop') ? $this->app->make('event-loop') : null;

        if(!$loop instanceof EventLoop)
        {
            return null;
        }

        // until() asks once before it turns and once before each turn: the third ask follows one turn.
        $asked = 0;

        try
        {
            $loop->until(function() use (&$asked): bool {
                return ++$asked > 2;
            });
        }
        catch(IOPoolsException)
        {
            // The loop is stopping or has no work left: the application is on its way out.
            return null;
        }

        if($loop->mail_handler && ($mail = $loop->registry->mail()))
        {
            $loop->mail_handler->handOff($mail, $loop);
        }

        if($loop->registry->pending())
        {
            return 0.0;
        }

        $due = $loop->registry->soonestDue();

        return is_null($due) ? null : max(0.0, ($due - hrtime(true)) / 1_000_000_000);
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

    /**
     * Answers the application's applicationShouldTerminate: when nothing else does. AppKit sends it for
     * Cmd+Q and the Dock's Quit; with no delegate AppKit ends the process there and then, so the
     * application never shuts down. Each staged or open window is asked to close instead, as GLFW does,
     * and AppKit is told to cancel.
     */
    private function answerTerminate(): void
    {
        $application = $this->application();

        if(is_null($application->delegate()))
        {
            $this->terminateDelegate = new ObjCDelegate('NSApplicationDelegate');
            $this->terminateDelegate->on('applicationShouldTerminate:', function(): int {
                foreach($this->windows as $window)
                {
                    if($window->status() != ProvisioningStatus::UNPROVISIONED)
                    {
                        $window->closeRequested();
                    }
                }

                return NSApplicationTerminateReply::CANCEL->value;
            });
            $application->setDelegate($this->terminateDelegate);
        }
    }

    /**
     * Takes back the delegate and the main menu the bridge gave the application, if they are still its.
     */
    private function releaseQuitHandling(): void
    {
        $application = $this->application();

        if($this->terminateDelegate && ($application->delegate()?->pointer() == $this->terminateDelegate->pointer()))
        {
            $application->setDelegate(null);
        }

        if($this->quitMenu && ($application->mainMenu()?->pointer() == $this->quitMenu->pointer()))
        {
            $application->setMainMenu(null);
        }

        [$this->terminateDelegate, $this->quitMenu] = [null, null];
    }

    private function application(): \NSApplication
    {
        /** @var AppkitWindowingAPI $api */
        $api = $this->api;

        return $api->application();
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