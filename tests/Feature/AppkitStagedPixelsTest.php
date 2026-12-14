<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * One real window in the whole file, staged by its one test, which asserts everything on it.
 */

/**
 * An online bridge over an application holding only its name and a logger that keeps what it is given.
 */
function stagedPixelsBridge(): AppkitWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['app' => ['name' => 'Staged Pixels']]));
    $app->registerInstance('log', test()->log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    });

    $bridge = new AppkitWindowBridge($app);
    $bridge->bringOnline();

    return test()->bridge = $bridge;
}

/**
 * A painter's frame: memory of one colour held by ext-posi, at a pitch wider than its rows, and the
 * rectangles it repainted.
 */
function stagedPainted(SurfaceGeometry $geometry, int $argb): PaintsMemory
{
    $pitch = ($geometry->width + 8) * 4;
    $address = posi_mem_alloc($pitch * $geometry->height);
    posi_mem_write($address, str_repeat(pack('V', $argb), intdiv($pitch * $geometry->height, 4)), 0);
    test()->buffers = [...test()->buffers, $address];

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
 * The BGRA bytes at ($x, $y) of the IOSurface the window's layer shows, rows counted from the top as the
 * painter's are, copied out with CFData.
 */
function stagedShown(NSWindow $native, int $x, int $y): string
{
    $surface = $native->contentView()->layer()->contents();
    $surface->lockWithOptionsSeed(kIOSurfaceLockReadOnly, 0);
    CFData::create(null, $surface->baseAddress() + ($y * $surface->bytesPerRow()) + ($x * 4), 4)->getBytes(new CFRange(0, 4), $bytes);
    $surface->unlockWithOptionsSeed(kIOSurfaceLockReadOnly, 0);

    return bin2hex($bytes);
}

beforeEach(function () {
    $this->buffers = [];
});

afterEach(function () {
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();

    foreach ($this->buffers as $address) {
        posi_mem_free($address);
    }
});

it('shows a pixel surface as its layer\'s contents, an IOSurface: its format, whole and partial frames, title, focus, close and quit requests, a new size and close()', function () {
    $bridge = stagedPixelsBridge();
    $application = NSApplication::sharedApplication();
    $surface = new PixelSurface();
    $window = $bridge->window('main')->queueSurface($surface)->stage(new WindowOptions(width: 160, height: 120, title: 'pixels'));
    $bridge->commit(0.02);
    $native = (fn () => $this->window)->call($window);
    $geometry = $surface->geometry();

    expect($window->status())->toBe(ProvisioningStatus::STAGED, implode(' ', $this->log->records))
        ->and($geometry->format)->toBe(PixelFormat::ARGB8888)
        ->and($geometry->width)->toBe((int) round(160 * $geometry->scale))
        ->and($surface->backing()->memory)->toBeNull();

    // The first frame is shown whole, then a second only in the rectangle the painter repainted.
    $blue = stagedPainted($geometry, 0xFF0000FF);

    expect($surface->present($blue))->toBeTrue(implode(' ', $this->log->records))
        ->and(stagedShown($native, 0, 0))->toBe('ff0000ff')
        ->and(stagedShown($native, $geometry->width - 1, $geometry->height - 1))->toBe('ff0000ff')
        ->and($native->contentView()->layer()->contentsScale())->toBe($geometry->scale);

    $blue->repaint(new Rect(2.0, 3.0, 4.0, 5.0), 0xFFFF0000);

    expect($surface->present($blue))->toBeTrue(implode(' ', $this->log->records))
        ->and($native->contentView()->layer()->contents())->toBeInstanceOf(IOSurface::class)
        ->and(stagedShown($native, 2, 3))->toBe('0000ffff')
        ->and(stagedShown($native, 5, 7))->toBe('0000ffff')
        ->and(stagedShown($native, 6, 7))->toBe('ff0000ff')
        ->and(stagedShown($native, 2, 8))->toBe('ff0000ff');

    // Each frame goes into a surface the window server is not reading, which is first brought up to date
    // with the rectangles of the frames it missed: the red one stays when a green one is shown elsewhere.
    $shownBefore = $native->contentView()->layer()->contents()->pointer();
    $bridge->commit(0.02);
    $blue->repaint(new Rect(20.0, 20.0, 3.0, 3.0), 0xFF00FF00);

    expect($surface->present($blue))->toBeTrue(implode(' ', $this->log->records))
        ->and($native->contentView()->layer()->contents()->pointer())->not->toBe($shownBefore)
        ->and(stagedShown($native, 21, 21))->toBe('00ff00ff')
        ->and(stagedShown($native, 2, 3))->toBe('0000ffff')
        ->and(stagedShown($native, 30, 30))->toBe('ff0000ff');

    // The title is set on the window AppKit made, and focus is read from it.
    $window->setTitle('renamed');

    expect($native->title())->toBe('renamed')
        ->and($window->focused())->toBe($native->isKeyWindow());

    // The close button's request reaches the window, which stays staged: the application decides.
    $requested = 0;
    $window->onCloseRequested(function () use (&$requested): void {
        $requested++;
    });
    $native->performClose(null);

    expect($requested)->toBe(1)
        ->and($window->status())->toBe(ProvisioningStatus::STAGED);

    // With no main menu of its own the application was given one whose item quits it on Cmd+Q. That
    // terminate: is answered with a close request on the window, and the process carries on.
    $quit = $application->mainMenu()?->itemAtIndex(0)?->submenu();

    expect($quit?->itemAtIndex(0)?->title())->toBe('Quit Staged Pixels')
        ->and($quit?->itemAtIndex(0)?->keyEquivalent())->toBe('q');

    $quit->performActionForItemAtIndex(0);

    expect($requested)->toBe(2)
        ->and($window->status())->toBe(ProvisioningStatus::STAGED);

    // At a new size the first frame is shown whole, whatever it names.
    $native->setContentSize(new NSSize(200.0, 150.0));

    for ($turn = 0; $turn < 40 && $surface->geometry()->width == $geometry->width; $turn++) {
        $bridge->commit(0.02);
    }

    $grown = $surface->geometry();
    $white = stagedPainted($grown, 0xFFFFFFFF);
    $white->changed = [new Rect(0.0, 0.0, 1.0, 1.0)];

    expect($grown->width)->toBe((int) round(200 * $grown->scale))
        ->and($surface->present($white))->toBeTrue(implode(' ', $this->log->records))
        ->and(stagedShown($native, $grown->width - 1, $grown->height - 1))->toBe('ffffffff');

    // Closing takes the pixels off the layer; going offline gives back the delegate and the menu.
    $layer = $native->contentView()->layer();
    $window->close();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($layer->contents())->toBeNull()
        ->and($bridge->takeOffline())->toBeTrue()
        ->and($application->delegate())->toBeNull()
        ->and($application->mainMenu())->toBeNull();

    $bridge->bringOnline();
})->skip(! extension_loaded('posi'), 'the test paints frames into memory ext-posi holds');
