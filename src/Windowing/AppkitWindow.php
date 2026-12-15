<?php

namespace Jovian\UIToolkits\Appkit\Windowing;

use NSPoint;
use NSWindow;
use ObjCDelegate;
use ObjCFocusView;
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
    protected ?NSWindow $window = null;

    /** Shows the pixels a pixel surface is handed as the content view's layer's contents. */
    protected ?LayerPixels $pixels = null;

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

    public function close(): static
    {
        if($this->window)
        {
            $this->runBeforeClose();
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
            $point = $view->convertPointFromView($inWindow, null);
            $bounds = $view->bounds();
            $x = $point->x - $bounds->x;
            $y = $view->isFlipped() ? $point->y - $bounds->y : ($bounds->y + $bounds->height) - $point->y;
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
