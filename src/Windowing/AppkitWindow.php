<?php

namespace Jovian\UIToolkits\Appkit\Windowing;

use NSPoint;
use NSWindow;
use ObjCDelegate;
use ObjCFocusView;
use NSDraggingInfo;
use NSDragOperation;
use Jovian\UIToolkits\Appkit\Toolkits\FileDrops;
use Jovian\UIToolkits\Appkit\Concerns\CountsFromTheTop;
use Surface\Windowing\Window;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Jovian\UIToolkits\Appkit\Drawing\LayerPixels;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\ChangesWindowMode;
use Surface\Contracts\Windowing\WindowPlace;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\HybridWindowState;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Windowing\StateMachines\StagedWindowState;
use Surface\Contracts\Windowing\StateMachines\WindowState;

class AppkitWindow extends Window implements MixedFunctionWindow, OutputsPixels, ChangesWindowMode
{
    use CountsFromTheTop;

    protected ?NSWindow $window = null;

    /** Shows the pixels a pixel surface is handed as the content view's layer's contents. */
    protected ?LayerPixels $pixels = null;

    protected ?ObjCDelegate $windowDelegate = null;

    /** Hands files dragged over the window to the primitives that accept them, once one has. */
    private ?FileDrops $fileDrops = null;

    /** @var array{style: int, frame: \NSRect, level: int}|null what the window was before it was laid bare over a display */
    private ?array $covered = null;

    /** @var array{0: WindowMode, 1: Display|null}|null a mode to take once AppKit has brought the window out of full screen */
    private ?array $wanted = null;

    /** Whether AppKit is moving the window into or out of its full screen. */
    private bool $moving = false;

    /** Whether the window is in AppKit's full screen: from AppKit's notice that it entered to its notice that it left. */
    private bool $full = false;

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
                $this->windowDelegate = $this->makeDelegate();
                $this->window->setDelegate($this->windowDelegate);
                $results = $this->provisioned($becomes);

                if($results && ($asked == 'stage'))
                {
                    /** @var AppkitWindowBridge $bridge */
                    $bridge = $this->bridge;
                    $bridge->provideQuitMenu();
                }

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

    /**
     * What answers AppKit for the window: its close button, and a drag over it. AppKit sends a drag only to a
     * window registered for what it carries, and an NSWindow hands each message of it to its delegate. What
     * AppKit describes the drag with is read while it asks and not kept.
     */
    private function makeDelegate(): ObjCDelegate
    {
        $delegate = new ObjCDelegate('NSWindowDelegate', 'NSDraggingDestination');
        $delegate->on('windowShouldClose:', function (): bool {
            $this->closeRequested();

            return false;
        });
        $this->followFullScreen($delegate);

        $delegate->on('draggingEntered:', function (NSDraggingInfo $drag): int {
            $operation = $this->fileDrops?->entered($drag->draggingPasteboard(), $drag->draggingLocation(), $drag->draggingSourceOperationMask());
            $drag->setNumberOfValidItemsForDrop($this->fileDrops?->count() ?? 0);

            return ($operation ?? NSDragOperation::NONE)->value;
        });
        $delegate->on('draggingUpdated:', function (NSDraggingInfo $drag): int {
            $operation = $this->fileDrops?->moved($drag->draggingLocation(), $drag->draggingSourceOperationMask());

            return ($operation ?? NSDragOperation::NONE)->value;
        });
        // Asked again while the pointer rests, a view that changes under it is noticed without a move.
        $delegate->on('wantsPeriodicDraggingUpdates', static fn (): bool => true);
        $delegate->on('prepareForDragOperation:', static fn (): bool => true);
        $delegate->on('performDragOperation:', function (NSDraggingInfo $drag): bool {
            return $this->fileDrops?->dropped($drag->draggingPasteboard(), $drag->draggingLocation(), $drag->draggingSourceOperationMask()) ?? false;
        });
        // Apple does not say which of the two follows files let go where none are taken.
        $delegate->on('draggingExited:', function (): void {
            $this->fileDrops?->left();
        });
        $delegate->on('draggingEnded:', function (): void {
            $this->fileDrops?->left();
        });

        return $delegate;
    }

    /**
     * Keeps a call that has AppKit track the mouse until it is done for the bridge's next pass of events.
     *
     * @param \Closure(): void $tracking
     * @param \Closure(): void $done called after it, with the thread the application's again
     */
    public function hold(\Closure $tracking, \Closure $done): void
    {
        $this->api()->hold($tracking, $done);
    }

    /**
     * Ends the wait for the next event, for something heard from the run loop that is not one.
     */
    public function endWait(): void
    {
        $this->api()->endWait();
    }

    /**
     * What hands files dragged over the window to the primitives in it; null while it holds no widgets.
     */
    public function fileDrops(): ?FileDrops
    {
        if(is_null($this->fileDrops) && ($window = $this->nativeWindow()))
        {
            $this->fileDrops = new FileDrops($window, $this->endWait(...));
        }

        return $this->fileDrops;
    }

    public function close(): static
    {
        if($this->window)
        {
            $this->runBeforeClose();
            $this->fileDrops = null;
            $this->pixels?->release($this->window->contentView()?->layer());
            $this->pixels = null;
            $this->window->setDelegate(null);
            $this->windowDelegate = null;

            if($this->api()->closeWindow($this->window))
            {
                $this->window = null;
                $this->covered = null;
                $this->wanted = null;
                $this->moving = false;
                $this->full = false;
                $this->unprovisioned();
            }
            else
            {
                $this->bridge->logFailure("AppKit did not close window [{$this->name}]: it is still on screen.");
            }
        }

        return $this;
    }

    /**
     * AppKit's number for the window while it is on screen, by which its events name it; 0 or less
     * otherwise, since AppKit numbers a window only once it is ordered in.
     */
    public function number(): int
    {
        return $this->window?->windowNumber() ?? 0;
    }

    /**
     * A point in the window's own coordinates as points from its content's upper-left corner, through the
     * content view, flipped or not, and whether it falls inside the content; null while the window is not up.
     *
     * @return array{0: float, 1: float, 2: bool}|null
     */
    public function contentPoint(NSPoint $inWindow): ?array
    {
        $view = $this->window?->contentView();
        $results = null;

        if($view)
        {
            [$x, $y] = $this->pointIn($view, $inWindow);
            $bounds = $view->bounds();
            $results = [$x, $y, ($x >= 0.0) && ($y >= 0.0) && ($x <= $bounds->width) && ($y <= $bounds->height)];
        }

        return $results;
    }

    /**
     * The height of the window's content in points, against which AppKit's bottom-up positions are
     * turned to top-down ones; 0 while it is not up.
     */
    public function contentHeight(): float
    {
        return $this->window?->contentView()?->bounds()->height ?? 0.0;
    }

    /**
     * Has the staged window's view compose text and call $text with what is committed, or stop with
     * null.
     *
     * @param \Closure(string): void|null $text
     * @return bool false when the window is not staged
     */
    public function textEntry(?\Closure $text): bool
    {
        $view = ($this->status() == ProvisioningStatus::STAGED) ? $this->window?->contentView() : null;

        if($view instanceof ObjCFocusView)
        {
            $this->api()->composeText($view, $text);
        }

        return $view instanceof ObjCFocusView;
    }

    protected function applyTitle(string $title): void
    {
        $this->window?->setTitle($title);
    }

    protected function readPlace(): ?WindowPlace
    {
        return is_null($this->window) ? null : $this->api()->placeOf($this->window);
    }

    protected function readFocused(): bool
    {
        return $this->window?->isKeyWindow() ?? false;
    }

    /**
     * The display AppKit has the window on, staged or opened by a toolkit; null while it is not open,
     * and while AppKit has it on no screen.
     */
    public function display(): ?Display
    {
        return is_null($this->window) ? null : $this->api()->displayOf($this->window);
    }

    /**
     * Asks AppKit for the mode. Borderless and windowed are taken on the spot. Full screen is entered
     * and left by AppKit over turns of its run loop, and AppKit drops an ask made while it is moving
     * the window. So a mode asked for while the window is in full screen, or on its way in or out,
     * is kept and taken once AppKit says it is done, and mode() is the new one then.
     */
    public function setMode(WindowMode $mode, ?Display $display = null): bool
    {
        if (is_null($this->window)) {
            $this->bridge->logFailure("Window [{$this->name}] was not taken to [{$mode->value}]: it is not open.");

            return false;
        }

        $api = $this->api();

        if ($this->moving) {
            // AppKit is moving the window: what was asked for is taken when it is done.
            $this->wanted = [$mode, $display];

            return true;
        }

        if ($this->full) {
            if ($mode !== WindowMode::FULL_SCREEN) {
                // Out of AppKit's full screen first; what was asked for is taken once it is out.
                $this->wanted = [$mode, $display];
                $this->moving = true;
                $api->toggleFullScreen($this->window);
            }

            return true;
        }

        if (!is_null($this->covered)) {
            $api->uncover($this->window, $this->covered);
            $this->covered = null;
        }

        if (!is_null($display)) {
            $api->moveOnto($this->window, $display);
        }

        if ($mode === WindowMode::BORDERLESS) {
            $this->covered = $api->cover($this->window, $display);
        } elseif ($mode === WindowMode::FULL_SCREEN) {
            $this->moving = true;
            $api->toggleFullScreen($this->window);
        }

        return true;
    }

    public function resize(int $width, int $height): bool
    {
        if (is_null($this->window) || $this->moving || $this->full || !is_null($this->covered) || ($width < 1) || ($height < 1)) {
            return false;
        }

        $this->api()->resize($this->window, $width, $height);

        return true;
    }

    /**
     * Full screen once AppKit says the window has entered it, and until AppKit says it has left;
     * borderless while it is laid bare over a display; otherwise windowed. A mode that was asked for
     * while AppKit was moving the window is taken here, the turn after AppKit is done.
     */
    protected function readMode(): ?WindowMode
    {
        if (is_null($this->window)) {
            return null;
        }

        if (!$this->moving && !is_null($this->wanted)) {
            [$mode, $display] = $this->wanted;
            $this->wanted = null;
            $this->setMode($mode, $display);
        }

        return match (true) {
            $this->full => WindowMode::FULL_SCREEN,
            !is_null($this->covered) => WindowMode::BORDERLESS,
            default => WindowMode::WINDOWED,
        };
    }

    /**
     * AppKit's notices of a window moving into and out of its full screen, whoever asked for it: this
     * window, the menu, or the window's own green button. The window is in full screen from the notice
     * that it entered to the notice that it left; a move AppKit gives up leaves it as it was.
     */
    private function followFullScreen(ObjCDelegate $delegate): void
    {
        $delegate->on('windowWillEnterFullScreen:', function (): void {
            $this->moving = true;
        });
        $delegate->on('windowDidEnterFullScreen:', function (): void {
            $this->moving = false;
            $this->full = true;
        });
        $delegate->on('windowWillExitFullScreen:', function (): void {
            $this->moving = true;
        });
        $delegate->on('windowDidExitFullScreen:', function (): void {
            $this->moving = false;
            $this->full = false;
        });
        $delegate->on('windowDidFailToEnterFullScreen:', function (): void {
            $this->moving = false;
            $this->full = false;
            $this->bridge->logFailure("Window [{$this->name}] stays out of full screen: AppKit gave up taking it there.");
        });
        $delegate->on('windowDidFailToExitFullScreen:', function (): void {
            $this->moving = false;
            $this->full = true;
            $this->bridge->logFailure("Window [{$this->name}] stays in full screen: AppKit gave up taking it out.");
        });
    }

    /**
     * The content view's size in pixels and the window's pixels per point. A pixel surface is told the
     * format the window shows pixels in.
     */
    protected function measure(): SurfaceGeometry
    {
        $geometry = $this->api()->measure($this->window);

        return ($this->drawingSurface() instanceof PixelSurface)
            ? new SurfaceGeometry($geometry->width, $geometry->height, $geometry->scale, PixelFormat::ARGB8888)
            : $geometry;
    }

    /**
     * Shows the changed rectangles as the content view's layer's contents; with no rectangle, or at a new
     * size, all of the pixels. What could not be shown is logged with its reason.
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        $geometry = $this->drawingSurface()?->geometry();
        $layer = $this->window?->contentView()?->layer();
        $refusal = match (true) {
            is_null($geometry) => 'it hosts no surface',
            is_null($layer) => 'its content view has no layer',
            default => ($this->pixels ??= new LayerPixels())->show($layer, $geometry, $pixels, ...$changed),
        };

        if ($refusal) {
            $this->logFailure("Window [{$this->name}] showed no frame: {$refusal}.");
        }

        return is_null($refusal);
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
