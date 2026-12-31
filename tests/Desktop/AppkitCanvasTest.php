<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\Mail\Views\CanvasAttached;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Jovian\UIToolkits\Appkit\UI\AppkitCanvas;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file: this test opens it and asserts everything on it.
 */

/**
 * A painter's frame: memory of one colour held by ext-posi, at a pitch wider than its rows, and the
 * rectangles it repainted.
 */
function canvasPainted(SurfaceGeometry $geometry, int $argb, array &$buffers): PaintsMemory
{
    $pitch = ($geometry->width + 8) * 4;
    $address = posi_mem_alloc($pitch * $geometry->height);
    posi_mem_write($address, str_repeat(pack('V', $argb), intdiv($pitch * $geometry->height, 4)), 0);
    $buffers[] = $address;

    return new class ($address, $pitch, $geometry) implements PaintsMemory {
        public array $changed = [];

        public function __construct(private int $address, private int $pitch, private SurfaceGeometry $geometry) {}

        /**
         * Repaints one rectangle of the memory in one colour, as a painter repaints only what changed.
         */
        public function repaint(Rect $rect, int $argb): void
        {
            for ($row = (int) $rect->y; $row < $rect->y + $rect->height; $row++) {
                posi_mem_write($this->address, str_repeat(pack('V', $argb), (int) $rect->width), ($row * $this->pitch) + ((int) $rect->x * 4));
            }

            $this->changed = [$rect];
        }

        public function memory(): ?PixelMemory
        {
            return new PixelMemory($this->address, $this->pitch);
        }

        public function geometry(): ?SurfaceGeometry
        {
            return $this->geometry;
        }

        public function formats(): array
        {
            return [PixelFormat::ARGB8888];
        }

        public function repainted(): array
        {
            return $this->changed;
        }
    };
}

/**
 * The BGRA bytes at ($x, $y) of the IOSurface a canvas's layer shows, rows counted from the top as the
 * painter's are, copied out with CFData.
 */
function canvasShown(NSView $view, int $x, int $y): string
{
    $surface = $view->layer()->contents();
    $surface->lockWithOptionsSeed(kIOSurfaceLockReadOnly, 0);
    CFData::create(null, $surface->baseAddress() + ($y * $surface->bytesPerRow()) + ($x * 4), 4)->getBytes(new CFRange(0, 4), $bytes);
    $surface->unlockWithOptionsSeed(kIOSurfaceLockReadOnly, 0);

    return bin2hex($bytes);
}

it('hosts a surface on the layer of a view in an open window, keeps it in line with the view, and lets it go when removed', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    };
    $app->registerInstance('log', $log);

    $windowBridge = new AppkitWindowBridge($app);
    $windowBridge->bringOnline();
    $toolkitBridge = new AppkitToolkitBridge($app);
    $buffers = [];

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit canvas', width: 480, height: 360)))->toBeTrue();

        $kit = $toolkitBridge->kit($window);
        $root = $kit->column('root');
        // Neither canvas has an intrinsic height. Give both room to draw in the same column.
        $fill = Style::empty()->withFill(Fill::BOTH)->withMinSize(new Size(64, 64));

        // A shader surface: claimed when the canvas is built, attached once the view is in the window.
        $shader = new ShaderSurface();
        /** @var AppkitCanvas $canvas */
        $canvas = $root->canvas('stage', $shader);
        $canvas->setStyle($fill);

        expect($canvas)->toBeInstanceOf(AppkitCanvas::class)
            ->and($shader->host())->toBe($canvas)
            ->and($shader->status())->toBe(AttachmentStatus::DETACHED);

        $mail = [];
        for ($turn = 0; $turn < 60 && !$canvas->drawable(); $turn++) {
            $windowBridge->commit(0.02);
            array_push($mail, ...$toolkitBridge->mailbox()->drain());
        }

        $view = $canvas->native();
        $native = $window->nativeWindow();
        $pixels = $view->convertRectToBacking($view->bounds());
        $geometry = $shader->geometry();
        $attached = array_values(array_filter($mail, static fn (object $m): bool => $m instanceof CanvasAttached));

        expect($canvas->drawable())->toBeTrue(implode(' ', $log->records))
            ->and($shader->status())->toBe(AttachmentStatus::ATTACHED)
            ->and($geometry->scale)->toBe($native->backingScaleFactor())
            ->and([$geometry->width, $geometry->height])->toBe([(int) round($pixels->width), (int) round($pixels->height)])
            ->and($geometry->width)->toBe((int) round(480 * $geometry->scale))
            ->and($geometry->format)->toBeNull()
            ->and($shader->backing()->handle->kind)->toBe(NativeHandleKind::COCOA_VIEW)
            ->and($shader->backing()->handle->address)->toBe($view->pointer())
            ->and($shader->backing()->handle->address)->not->toBe(0)
            ->and(NSView::fromPointer($shader->backing()->handle->address)->layer()->pointer())->toBe($view->layer()->pointer())
            ->and($shader->backing()->memory)->toBeNull()
            ->and($attached)->toHaveCount(1)
            ->and([$attached[0]->window, $attached[0]->path, $attached[0]->uuid])->toBe(['main', 'root.stage', $canvas->uuid()]);

        // The window grows: the surface is reshaped the turn the view is, and the canvas says so.
        $before = $shader->generation();
        $native->setContentSize(new NSSize(640.0, 400.0));

        $mail = [];
        for ($turn = 0; $turn < 60 && $shader->geometry()->width == $geometry->width; $turn++) {
            $windowBridge->commit(0.02);
            array_push($mail, ...$toolkitBridge->mailbox()->drain());
        }

        $grown = $view->convertRectToBacking($view->bounds());
        $resized = array_values(array_filter($mail, static fn (object $m): bool => $m instanceof CanvasResized));

        expect($shader->generation())->toBeGreaterThan($before)
            ->and([$shader->geometry()->width, $shader->geometry()->height])->toBe([(int) round($grown->width), (int) round($grown->height)])
            ->and($shader->geometry()->width)->toBe((int) round(640 * $geometry->scale))
            ->and($shader->backing()->handle->address)->toBe($view->pointer())
            ->and($resized)->not->toBeEmpty()
            ->and([end($resized)->width, end($resized)->height])->toBe([$shader->geometry()->width, $shader->geometry()->height]);

        // A pixel surface is given the view too: AppKit lends no memory.
        $pixel = new PixelSurface();
        /** @var AppkitCanvas $second */
        $second = $root->canvas('picture', $pixel);
        $second->setStyle($fill);

        for ($turn = 0; $turn < 60 && !$second->drawable(); $turn++) {
            $windowBridge->commit(0.02);
        }

        expect($second->drawable())->toBeTrue(implode(' ', $log->records))
            ->and($pixel->backing()->handle->kind)->toBe(NativeHandleKind::COCOA_VIEW)
            ->and($pixel->backing()->handle->address)->toBe($second->native()->pointer())
            ->and($pixel->backing()->handle->address)->not->toBe($shader->backing()->handle->address)
            ->and($pixel->backing()->memory)->toBeNull()
            ->and($pixel->geometry()->format)->toBe(PixelFormat::ARGB8888);

        // A frame is shown whole as the layer's contents, then a second only in the rectangle repainted.
        $picture = $second->native();
        $painted = canvasPainted($pixel->geometry(), 0xFF0000FF, $buffers);
        $edge = [$pixel->geometry()->width - 1, $pixel->geometry()->height - 1];

        expect($pixel->present($painted))->toBeTrue(implode(' ', $log->records))
            ->and($picture->layer()->contents())->toBeInstanceOf(IOSurface::class)
            ->and(canvasShown($picture, 0, 0))->toBe('ff0000ff')
            ->and(canvasShown($picture, ...$edge))->toBe('ff0000ff')
            ->and($picture->layer()->contentsScale())->toBe($pixel->geometry()->scale);

        $painted->repaint(new Rect(2.0, 3.0, 4.0, 5.0), 0xFFFF0000);

        expect($pixel->present($painted))->toBeTrue(implode(' ', $log->records))
            ->and(canvasShown($picture, 2, 3))->toBe('0000ffff')
            ->and(canvasShown($picture, 5, 7))->toBe('0000ffff')
            ->and(canvasShown($picture, 6, 7))->toBe('ff0000ff')
            ->and(canvasShown($picture, ...$edge))->toBe('ff0000ff');

        // A named graphics API has no creation switch: the canvas is built with nothing to host.
        $named = new ShaderSurface('metal');
        $refused = $root->canvas('refused', $named);

        expect($refused->drawingSurface())->toBeNull()
            ->and($named->host())->toBeNull()
            ->and(implode(' ', $log->records))->toContain('Canvas [root.refused] did not take its surface: AppKit has no creation switch for [metal].');

        // Removing the canvas lets the surface go before the view leaves the window.
        $canvas->remove();

        expect($shader->status())->toBe(AttachmentStatus::DETACHED)
            ->and($shader->host())->toBeNull()
            ->and($view->superview())->toBeNull();

        // Closing the window removes what is in it, so the other surface is let go as well.
        $window->close();

        expect($second->isRemoved())->toBeTrue()
            ->and($pixel->status())->toBe(AttachmentStatus::DETACHED)
            ->and($pixel->host())->toBeNull()
            ->and($picture->layer()->contents())->toBeNull();
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();

        foreach ($buffers as $address) {
            posi_mem_free($address);
        }
    }
})->skip(! extension_loaded('posi'), 'the test paints frames into memory ext-posi holds');
