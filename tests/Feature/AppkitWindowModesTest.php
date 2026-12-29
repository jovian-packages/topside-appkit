<?php

use Psr\Log\NullLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Voyager\Workflows\Runtimes\LoopRuntime;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\ListsDisplays;
use Surface\Contracts\Windowing\ChangesWindowMode;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file, run alone and with Angel's go-ahead: it is laid over a whole
 * display and taken into AppKit's full screen, which moves it to a space of its own.
 *
 * Nothing here assumes which displays there are: the display is the one AppKit says the window is on.
 */
it('lists the displays, lays a staged window over one, takes it to full screen, and brings it back to the size it had', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $app->registerInstance('log', new NullLogger());
    $loop = LoopRuntime::standalone()->loop();
    $app->registerInstance('event-loop', $loop);

    $bridge = new AppkitWindowBridge($app);
    $bridge->bringOnline();
    $loop->resource('library', $bridge->factoryResource($loop->descriptor()));

    // The loop is turned until something is true. The seconds are only so a test that never gets there ends.
    $until = static function (Closure $met, float $seconds = 8.0) use ($loop): bool {
        $end = microtime(true) + $seconds;
        $loop->until(static fn (): bool => $met() || microtime(true) > $end);

        return $met();
    };

    try {
        $window = $bridge->window('main');
        $window->queueSurface($surface = new ShaderSurface())->stage(new WindowOptions(title: 'AppKit modes', width: 480, height: 320));
        $changes = [];
        $window->onModeChanged(function (WindowMode $mode) use (&$changes): void {
            $changes[] = $mode;
        });

        expect($bridge)->toBeInstanceOf(ListsDisplays::class)
            ->and($window)->toBeInstanceOf(ChangesWindowMode::class)
            ->and($bridge->displays())->not->toBe([])
            ->and($bridge->displays()[0])->toBeInstanceOf(Display::class)
            ->and($window->mode())->toBe(WindowMode::WINDOWED);

        $until(fn (): bool => $surface->drawable());
        $display = $bridge->displayOf($window);
        $windowed = $surface->geometry();
        $whole = [(int) round($display->width * $display->scale), (int) round($display->height * $display->scale)];

        expect($display)->not->toBeNull()
            ->and(array_map(fn (Display $listed) => $listed->id, $bridge->displays()))->toContain($display->id)
            ->and([$windowed->width, $windowed->height])->toBe([(int) round(480 * $display->scale), (int) round(320 * $display->scale)]);

        // Laid bare over the whole display: the surface is the display's size in pixels.
        expect($window->setMode(WindowMode::BORDERLESS))->toBeTrue()
            ->and($until(fn (): bool => $window->mode() === WindowMode::BORDERLESS))->toBeTrue()
            ->and($until(fn (): bool => [$surface->geometry()->width, $surface->geometry()->height] === $whole))->toBeTrue()
            ->and($window->resize(200, 100))->toBeFalse();

        // Back to a window: the size it had.
        expect($window->setMode(WindowMode::WINDOWED))->toBeTrue()
            ->and($until(fn (): bool => $window->mode() === WindowMode::WINDOWED))->toBeTrue()
            ->and($until(fn (): bool => $surface->geometry() == $windowed))->toBeTrue();

        // AppKit's own full screen, entered and left over turns of its run loop.
        expect($window->setMode(WindowMode::FULL_SCREEN))->toBeTrue()
            ->and($until(fn (): bool => $window->mode() === WindowMode::FULL_SCREEN))->toBeTrue()
            ->and($surface->geometry()->width)->toBe($whole[0]);

        expect($window->setMode(WindowMode::WINDOWED))->toBeTrue()
            ->and($until(fn (): bool => $window->mode() === WindowMode::WINDOWED))->toBeTrue()
            ->and($until(fn (): bool => $surface->geometry() == $windowed))->toBeTrue();

        // Resized from code while it is a window.
        expect($window->resize(400, 300))->toBeTrue()
            ->and($until(fn (): bool => $surface->geometry()->width === (int) round(400 * $display->scale)))->toBeTrue()
            ->and($changes)->toBe([WindowMode::BORDERLESS, WindowMode::WINDOWED, WindowMode::FULL_SCREEN, WindowMode::WINDOWED]);

        // Asked out of full screen while AppKit is still moving the window into it. AppKit drops an ask
        // made mid-move, so the window keeps it: it enters, then leaves, and ends as a window.
        $resized = $surface->geometry();

        expect($window->setMode(WindowMode::FULL_SCREEN))->toBeTrue()
            ->and($window->setMode(WindowMode::WINDOWED))->toBeTrue()
            ->and($until(function () use (&$changes): bool {
                return count($changes) === 6;
            }))->toBeTrue()
            ->and(array_slice($changes, 4))->toBe([WindowMode::FULL_SCREEN, WindowMode::WINDOWED])
            ->and($until(fn (): bool => $surface->geometry() == $resized))->toBeTrue()
            ->and($window->resize(480, 320))->toBeTrue();
    } finally {
        $loop->forget('library');
        $bridge->window('main')->close();
        $bridge->takeOffline();
    }
});
