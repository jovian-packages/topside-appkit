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
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\HybridWindowState;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Windowing\StateMachines\StagedWindowState;
use Surface\Contracts\Windowing\StateMachines\WindowState;

class AppkitWindow extends Window implements MixedFunctionWindow, OutputsPixels
{
    use CountsFromTheTop;

    protected ?NSWindow $window = null;

    /** Shows the pixels a pixel surface is handed as the content view's layer's contents. */
    protected ?LayerPixels $pixels = null;

    protected ?ObjCDelegate $windowDelegate = null;

    /** Hands files dragged over the window to the primitives that accept them, once one has. */
    private ?FileDrops $fileDrops = null;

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

    protected function readFocused(): bool
    {
        return $this->window?->isKeyWindow() ?? false;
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
