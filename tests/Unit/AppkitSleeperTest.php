<?php

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Voyager\IOPools\Resources\WakeSource;
use Voyager\IOPools\Waiter\Wakes\Readable;
use Voyager\Workflows\Runtimes\LoopRuntime;
use Voyager\Contracts\IOPools\LoopResources\Sleepable;
use Surface\Contracts\Windowing\Exceptions\LoopResourceException;
use Jovian\UIToolkits\Appkit\Windowing\AppkitSleeper;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

function appkitSleeperBridge(): AppkitWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));

    return test()->bridge = new AppkitWindowBridge($app);
}

/**
 * Puts the bridge's resource on a real loop and has a child process write to a pipe the loop watches,
 * 150ms in. A two second loop timer is the only other thing that ends the loop's wait.
 *
 * @return bool whether the pipe, not the timer, ended the wait
 */
function appkitSleeperBridgeHearsPipe(AppkitWindowBridge $bridge): bool
{
    $loop = LoopRuntime::standalone()->loop();
    $resource = $bridge->factoryResource($loop->descriptor());

    $child = proc_open(['/bin/sh', '-c', 'sleep 0.15; printf x'], [1 => ['pipe', 'w']], $pipes);
    stream_set_blocking($pipes[1], false);

    $source = new class($pipes[1]) extends WakeSource {
        public bool $woke = false;

        public function __construct(public mixed $stream) {}

        public function wakes(): array
        {
            return $this->woke ? [] : [new Readable($this->stream)];
        }

        public function woke(array $fired): void
        {
            $this->woke = true;
            fread($this->stream, 8);
        }
    };

    $loop->resource('library', $resource);
    $loop->resource('pipe', $source);
    $timed_out = false;
    $guard = $loop->at(2.0, function() use (&$timed_out) {
        $timed_out = true;
    });

    $loop->until(fn() => $source->woke || $timed_out);

    $loop->forget('pipe');
    $loop->forget('library');
    $guard->cancel();
    proc_close($child);

    return $source->woke && !$timed_out;
}

afterEach(function () {
    $this->bridge->takeOffline();
    $this->bridge->forgetResource();
});

it('throws from factoryResource() when no descriptor is given', function() {
    expect(fn() => appkitSleeperBridge()->factoryResource())->toThrow(LoopResourceException::class);
});

it('makes a sleeper from factoryResource() when given a descriptor', function() {
    $resource = appkitSleeperBridge()->factoryResource(LoopRuntime::standalone()->loop()->descriptor());

    expect($resource)->toBeInstanceOf(AppkitSleeper::class)
        ->and($resource)->toBeInstanceOf(Sleepable::class);
});

it('wakes with the loop while the library is online', function() {
    $bridge = appkitSleeperBridge();
    $bridge->bringOnline();

    expect(appkitSleeperBridgeHearsPipe($bridge))->toBeTrue();
});

it('wakes with the loop while the library is offline', function() {
    expect(appkitSleeperBridgeHearsPipe(appkitSleeperBridge()))->toBeTrue();
});

it('hands back the same resource until the descriptor changes or the resource is forgotten', function() {
    $bridge = appkitSleeperBridge();
    $descriptor = LoopRuntime::standalone()->loop()->descriptor();
    $another = $descriptor + 1;
    $resource = $bridge->factoryResource($descriptor);

    expect($bridge->factoryResource($descriptor))->toBe($resource)
        ->and($bridge->factoryResource($another))->not->toBe($resource);

    $resource = $bridge->factoryResource($another);
    $bridge->forgetResource();

    expect($bridge->factoryResource($another))->not->toBe($resource);
});
