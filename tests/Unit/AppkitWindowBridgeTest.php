<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/**
> use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge

> $bridge = new AppkitWindowBridge()

= Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge {#7025}

> $bridge->bringOnline()

= true

> $bridge->takeOffline()

= true
 */

/**
 * An application holding only config and a logger that keeps what it is given.
 */
function appkitApp(array $config = []): RenderedInstance
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository($config));
    $app->registerInstance('log', new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
        }
    });

    return $app;
}

function appkitBridge(): AppkitWindowBridge
{
    return new AppkitWindowBridge(appkitApp());
}

afterEach(function () {
    appkitBridge()->takeOffline();
});

it('brings the appkit library online with bringOnline()', function() {
    $bridge = appkitBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and(NSApplication::sharedApplication()->activationPolicy())->toBe(NSApplicationActivationPolicy::REGULAR);
});

it('takes the appkit library offline with takeOffline()', function() {
    $bridge = appkitBridge();
    $bridge->bringOnline();

    expect($bridge->takeOffline())->toBeTrue()
        ->and(NSApplication::sharedApplication()->activationPolicy())->toBe(NSApplicationActivationPolicy::PROHIBITED);
});

it('returns true when calling bringOnline() when calling it a second time after the first bringOnline() returns true.', function() {
    $bridge = appkitBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and($bridge->bringOnline())->toBeTrue()
        ->and(NSApplication::sharedApplication()->activationPolicy())->toBe(NSApplicationActivationPolicy::REGULAR);
});

it('returns true when calling takeOffline() when calling it a second time after the first takeOffline() returns true.', function() {
    $bridge = appkitBridge();
    $bridge->bringOnline();

    expect($bridge->takeOffline())->toBeTrue()
        ->and($bridge->takeOffline())->toBeTrue()
        ->and(NSApplication::sharedApplication()->activationPolicy())->toBe(NSApplicationActivationPolicy::PROHIBITED);
});

it('returns true when going online, coming offline then back online.', function() {
    $bridge = appkitBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and($bridge->takeOffline())->toBeTrue()
        ->and($bridge->bringOnline())->toBeTrue()
        ->and(NSApplication::sharedApplication()->activationPolicy())->toBe(NSApplicationActivationPolicy::REGULAR);
});

it('answers online from a second bridge once the first brought the library online', function() {
    $first = appkitBridge();
    $second = appkitBridge();
    $first->bringOnline();

    expect($second->bringOnline())->toBeTrue()
        ->and($second->takeOffline())->toBeTrue()
        ->and($first->takeOffline())->toBeTrue();
});
