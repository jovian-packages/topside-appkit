<?php

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

function appkitEventsBridge(): AppkitWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));

    return test()->bridge = new AppkitWindowBridge($app);
}

/**
 * Whether the window server is showing the library's own window behind one of the package's windows.
 */
function appkitWindowOnScreen(object $window): bool
{
    $native = (fn() => $this->window)->call($window);

    return ($native->occlusionState() & NSWindowOcclusionState::VISIBLE->value) != 0;
}

afterEach(function () {
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('returns false from commit() while the library is offline', function() {
    expect(appkitEventsBridge()->commit())->toBeFalse();
});

it('returns true from commit() while the library is online', function() {
    $bridge = appkitEventsBridge();
    $bridge->bringOnline();

    expect($bridge->commit())->toBeTrue()
        ->and($bridge->commit(0.01))->toBeTrue()
        ->and($bridge->commit(-1.0))->toBeTrue();
});

it('leaves an opened window off screen until events are processed, and on screen after', function() {
    $bridge = appkitEventsBridge();
    $bridge->bringOnline();
    $window = $bridge->window('main');
    $window->open();

    expect(appkitWindowOnScreen($window))->toBeFalse();

    for($pass = 0; $pass < 20 && !appkitWindowOnScreen($window); $pass++)
    {
        $bridge->commit(0.1);
    }

    expect(appkitWindowOnScreen($window))->toBeTrue();
});
