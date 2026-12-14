<?php

declare(strict_types=1);

/*
 * Sets one line with Core Text in this process and paints it through one route, as a child process
 * of the test that runs it: routed-text.php <route> [paragraph]. With "paragraph" it sets and
 * paints a paragraph in place of the line. It reports the painted pixels' hash.
 */

use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\IOPools\ResourceRegistry;
use Surface\Painting\Testing\WatchedScript;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Painting\PaintingRoute;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Jovian\UIToolkits\Appkit\Painting\CoreGraphicsPaintingBridge;

$autoload = dirname(__DIR__, 2).'/vendor/autoload.php';
require $autoload;
require __DIR__.'/text-check.php';

$app = makeCoreTextApp();
$paragraph = ($argv[2] ?? '') === 'paragraph';
$run = $paragraph ? coreTextParagraph() : coreTextLine();

if (is_null($run)) {
    WatchedScript::report(['error' => 'the line was not set']);
    exit(1);
}

$route = PaintingRoute::from($argv[1]);
$registry = new ResourceRegistry();
$loop = new EventLoop($registry, new LoopWaiter($registry, new StreamSelectWaiterBackend(), 5_000_000), new GuzzlePromiseEngine());
$router = new PaintingRouter($app, $loop, $autoload);
$painter = $router->painter('text', new CoreGraphicsPaintingBridge($app), $route);

// A thread paints into memory this side owns; a worker process paints into its own shared memory.
$pitch = CORE_TEXT_WIDTH * 4;
$target = $route === PaintingRoute::PROCESS ? 0 : posi_mem_alloc($pitch * CORE_TEXT_HEIGHT);
$result = ['error' => null, 'pixels' => null, 'ink' => null];

try {
    $prepared = $painter->prepare(
        new SurfaceGeometry(CORE_TEXT_WIDTH, CORE_TEXT_HEIGHT),
        PixelFormat::ARGB8888,
        $target === 0 ? null : new PixelMemory($target, $pitch),
    );

    if (!$prepared) {
        $result['error'] = "the painter did not prepare on the {$route->value} route";
    } else {
        $answer = $loop->await($painter->submit(coreTextBuffer($run)));

        if ($answer->ok) {
            $pixels = coreTextPixels($painter->memory());
            $result['pixels'] = md5($pixels);
            $result['ink'] = ($paragraph ? coreTextParagraphInk($pixels, $run) : coreTextInk($pixels, $run))['inside'] > 0;
        } else {
            $result['error'] = "the line did not paint on the {$route->value} route: {$answer->error}";
        }
    }
} finally {
    $painter->release();
    $router->shutdown();

    if ($target !== 0) {
        posi_mem_free($target);
    }
}

WatchedScript::report($result);
