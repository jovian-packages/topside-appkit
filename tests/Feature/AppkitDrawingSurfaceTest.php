<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * One real window in the whole file: the first test stages it and asserts everything on it. The other
 * tests are refusals, which open none.
 */

/**
 * An online bridge over an application holding only config and a logger that keeps what it is given.
 */
function surfaceAppkitBridge(): AppkitWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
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

afterEach(function () {
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('gives a surface the layer of a view that is the window\'s whole content, and detaches it at close()', function() {
    $bridge = surfaceAppkitBridge();
    $surface = new ShaderSurface();
    $window = $bridge->window('main')->queueSurface($surface)->stage(new WindowOptions(width: 320, height: 240));
    $bridge->commit();

    $native = (fn() => $this->window)->call($window);
    $geometry = $surface->geometry();

    expect($window->status())->toBe(ProvisioningStatus::STAGED, implode(' ', $this->log->records))
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->host())->toBe($window)
        ->and($window->drawable())->toBeTrue()
        ->and($geometry->scale)->toBe($native->backingScaleFactor())
        ->and([$geometry->width, $geometry->height])->toBe([(int) round(320 * $geometry->scale), (int) round(240 * $geometry->scale)])
        ->and($geometry->format)->toBeNull()
        ->and($surface->backing()->handle->kind)->toBe(NativeHandleKind::COCOA_LAYER)
        ->and($surface->backing()->handle->address)->toBe($native->contentView()->layer()->pointer())
        ->and($surface->backing()->handle->address)->not->toBe(0)
        ->and($surface->backing()->memory)->toBeNull();

    $attached = $surface->generation();
    $window->close();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->generation())->toBeGreaterThan($attached)
        ->and($window->drawingSurface())->toBe($surface)
        ->and((fn() => $this->window)->call($window))->toBeNull();
});

it('refuses a named graphics API, having no creation switch for one, before making a window', function() {
    $bridge = surfaceAppkitBridge();
    $surface = new ShaderSurface('metal');
    $window = $bridge->window('main')->queueSurface($surface)->stage();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and((fn() => $this->window)->call($window))->toBeNull()
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and(implode(' ', $this->log->records))->toContain('AppKit has no creation switch for [metal]');
});

it('refuses to open a window while a surface is queued for a stage, before making one', function() {
    $bridge = surfaceAppkitBridge();
    $surface = new PixelSurface();
    $window = $bridge->window('main')->queueSurface($surface);

    expect($window->open())->toBeFalse()
        ->and((fn() => $this->window)->call($window))->toBeNull()
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and(implode(' ', $this->log->records))->toContain('a surface is queued for a stage');
});
