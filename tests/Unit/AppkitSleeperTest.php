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

it('keeps the loop turning while AppKit holds the thread in its event tracking mode', function() {
    // A held slider, an open menu and a window being resized are each followed by a loop of AppKit's
    // own, inside sendEvent. Here an event's monitor runs the run loop in that mode for 0.6 seconds,
    // with no mouse and no window. A loop timer due 0.2 seconds in fires during it, not after it.
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $loop = LoopRuntime::standalone()->loop();
    $app->registerInstance('event-loop', $loop);
    $bridge = $this->bridge = new AppkitWindowBridge($app);
    $bridge->bringOnline();
    $loop->resource('library', $bridge->factoryResource($loop->descriptor()));

    $began = null;
    $ended = null;
    $fired = null;
    $mode = null;

    $monitor = NSEvent::addLocalMonitorForEventsMatchingMaskHandler(NSEventMask::APPLICATION_DEFINED, function(NSEvent $event) use (&$began, &$ended): NSEvent {
        if($event->data1() === 7707)
        {
            $began = microtime(true);

            while(microtime(true) - $began < 0.6)
            {
                CFRunLoop::runInMode(NSEventTrackingRunLoopMode, 0.05, false);
            }

            $ended = microtime(true);
        }

        return $event;
    });

    $loop->at(0.2, function() use (&$fired, &$mode) {
        $fired = microtime(true);
        $mode = CFRunLoop::getCurrent()->copyCurrentMode();
    });
    $guard = $loop->at(3.0, fn() => null);

    NSApplication::sharedApplication()->postEventAtStart(NSEvent::otherEventWithTypeLocationModifierFlagsTimestampWindowNumberContextSubtypeData1Data2(
        NSEventType::APPLICATION_DEFINED, new NSPoint(0, 0), 0, 0.0, 0, null, 0, 7707, 0,
    ), false);

    $loop->until(function() use (&$ended, $guard): bool {
        return !is_null($ended) || is_null($guard->dueAt());
    });

    NSEvent::removeMonitor($monitor);
    $guard->cancel();
    $loop->forget('library');

    expect($began)->not->toBeNull()
        ->and($ended)->not->toBeNull()
        ->and($fired)->not->toBeNull()
        ->and($fired)->toBeLessThan($ended - 0.2)
        ->and($mode)->toBe(NSEventTrackingRunLoopMode);
});
