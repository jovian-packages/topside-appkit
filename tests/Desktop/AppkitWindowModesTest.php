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

    // Turned until the window system has said so. A window it never moves ends with the file's own limit.
    $until = static fn (Closure $met) => $loop->until($met);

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
        expect($display)->not->toBeNull()
            ->and(array_map(fn (Display $listed) => $listed->id, $bridge->displays()))->toContain($display->id);

        // It has another size than it opened with, which is the one it has to come back to.
        $window->resize(400, 300);
        $until(fn (): bool => $surface->geometry()->width === (int) round(400 * $display->scale));
        $windowed = $surface->geometry();
        $whole = [(int) round($display->width * $display->scale), (int) round($display->height * $display->scale)];
        $is = fn (WindowMode $mode): bool => $window->mode() === $mode
            && ($mode === WindowMode::WINDOWED ? $surface->geometry() == $windowed : [$surface->geometry()->width, $surface->geometry()->height] === $whole);

        foreach ([WindowMode::BORDERLESS, WindowMode::WINDOWED, WindowMode::FULL_SCREEN, WindowMode::WINDOWED] as $mode) {
            expect($window->setMode($mode))->toBeTrue();
            $until(fn (): bool => $is($mode));
            expect($window->resize(400, 300))->toBe($mode === WindowMode::WINDOWED);
        }

        expect($changes)->toBe([WindowMode::BORDERLESS, WindowMode::WINDOWED, WindowMode::FULL_SCREEN, WindowMode::WINDOWED]);
    } finally {
        $loop->forget('library');
        $bridge->forgetResource();
        $bridge->window('main')->close();
        $bridge->takeOffline();
    }
});
