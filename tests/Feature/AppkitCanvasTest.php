<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Toolkits\UI\Fill;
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

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit canvas', width: 480, height: 360)))->toBeTrue();

        $kit = $toolkitBridge->kit($window);
        $root = $kit->column('root');
        $fill = Style::empty()->withFill(Fill::BOTH);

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
            ->and($shader->backing()->handle->kind)->toBe(NativeHandleKind::COCOA_LAYER)
            ->and($shader->backing()->handle->address)->toBe($view->layer()->pointer())
            ->and($shader->backing()->handle->address)->not->toBe(0)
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
            ->and($shader->backing()->handle->address)->toBe($view->layer()->pointer())
            ->and($resized)->not->toBeEmpty()
            ->and([end($resized)->width, end($resized)->height])->toBe([$shader->geometry()->width, $shader->geometry()->height]);

        // A pixel surface is given the layer too: AppKit lends no memory.
        $pixel = new PixelSurface();
        /** @var AppkitCanvas $second */
        $second = $root->canvas('picture', $pixel);
        $second->setStyle($fill);

        for ($turn = 0; $turn < 60 && !$second->drawable(); $turn++) {
            $windowBridge->commit(0.02);
        }

        expect($second->drawable())->toBeTrue(implode(' ', $log->records))
            ->and($pixel->backing()->handle->kind)->toBe(NativeHandleKind::COCOA_LAYER)
            ->and($pixel->backing()->handle->address)->toBe($second->native()->layer()->pointer())
            ->and($pixel->backing()->handle->address)->not->toBe($shader->backing()->handle->address)
            ->and($pixel->backing()->memory)->toBeNull();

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
            ->and($pixel->host())->toBeNull();
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
