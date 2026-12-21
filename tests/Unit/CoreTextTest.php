<?php

use Surface\Fonts\Text;
use Surface\Fonts\FontLoading;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Painting\Testing\WatchedScript;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\Source;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Painting\Testing\SceneLog as RecordingLog;
use Jovian\UIToolkits\Appkit\Fonts\CoreTextText;
use Jovian\UIToolkits\Appkit\Fonts\CoreTextFontsAPI;
use Jovian\UIToolkits\Appkit\Painting\CoreGraphicsPaintingBridge;

require_once dirname(__DIR__).'/Fixtures/text-check.php';

/**
 * The line painted in $source by a Core Graphics painter in this process, as read out of its target.
 */
function paintCoreTextLineHere(int|Source $source = 0xFFFFFFFF, ?TextAlign $paragraph = null): array
{
    $log = new RecordingLog();
    $app = makeCoreTextApp($log);
    $run = is_null($paragraph) ? coreTextLine() : coreTextParagraph($paragraph);
    $bridge = new CoreGraphicsPaintingBridge($app);
    $pitch = CORE_TEXT_WIDTH * 4;
    $target = posi_mem_alloc($pitch * CORE_TEXT_HEIGHT);
    $result = ['run' => $run, 'log' => $log, 'painted' => false, 'pixels' => ''];

    expect($bridge->bringOnline())->toBeTrue();
    $painter = $bridge->painter('text');

    try {
        $prepared = $painter->prepare(
            new SurfaceGeometry(CORE_TEXT_WIDTH, CORE_TEXT_HEIGHT),
            PixelFormat::ARGB8888,
            new PixelMemory($target, $pitch),
        );

        if ($prepared && !is_null($run)) {
            $result['painted'] = $painter->render(coreTextBuffer($run, $source));
            $result['pixels'] = coreTextPixels($painter->memory());
        }
    } finally {
        $painter->release();
        $bridge->takeOffline();
        posi_mem_free($target);
    }

    return $result;
}

it('sets a line in the app\'s font with core text, and its core graphics painter draws it inside the line\'s box', function () {
    $here = paintCoreTextLineHere();
    $run = $here['run'];

    expect($run)->not->toBeNull()
        ->and($run->library())->toBe('coretext')
        ->and($run->outline())->toBeNull()
        ->and($run->text())->toBe('Hamburgefonstiv')
        ->and($run->count())->toBe(strlen('Hamburgefonstiv'))
        ->and($run->advance())->toBeGreaterThan(0.0)
        ->and($run->ascent())->toBeGreaterThan(0.0)
        ->and($run->descent())->toBeGreaterThan(0.0)
        ->and($here['painted'])->toBeTrue()
        ->and($here['log']->warnings())->toBe([]);

    $ink = coreTextInk($here['pixels'], $run);

    expect($ink['inside'])->toBeGreaterThan(0)
        ->and($ink['outside'])->toBe(0);
});

it('fills the line with a gradient through its glyphs, inside the line\'s box', function () {
    $red_to_blue = new LinearGradient(8.0, 0.0, 300.0, 0.0, [new ColorStop(0.0, 0xFFFF0000), new ColorStop(1.0, 0xFF0000FF)]);
    $here = paintCoreTextLineHere($red_to_blue);
    $ink = coreTextInk($here['pixels'], $here['run']);

    expect($here['painted'])->toBeTrue()
        ->and($here['log']->warnings())->toBe([])
        ->and($ink['inside'])->toBeGreaterThan(0)
        ->and($ink['outside'])->toBe(0)
        ->and($ink['red'])->toBeGreaterThan(0)
        ->and($ink['blue'])->toBeGreaterThan(0);
});

it('paints the line through the thread route as it paints it here', function () {
    $here = md5(paintCoreTextLineHere()['pixels']);
    $run = WatchedScript::run(dirname(__DIR__).'/Fixtures/routed-text.php', ['thread'], 60.0);

    expect($run['timed_out'])->toBeFalse('The thread route hung.')
        ->and($run['result'])->toBe(['error' => null, 'pixels' => $here, 'ink' => true], $run['output']);
})->skip(! extension_loaded('parallel'), 'the thread route runs in a parallel\\Runtime, which needs ext-parallel on a thread-safe PHP');

it('paints the line through the process route as it paints it here', function () {
    $here = md5(paintCoreTextLineHere()['pixels']);
    $run = WatchedScript::run(dirname(__DIR__).'/Fixtures/routed-text.php', ['process'], 60.0);

    expect($run['timed_out'])->toBeFalse('The process route hung.')
        ->and($run['result'])->toBe(['error' => null, 'pixels' => $here, 'ink' => true], $run['output']);
});

it('sets a paragraph to a width with core text, and its core graphics painter draws its lines inside the paragraph\'s box, aligned', function () {
    $here = paintCoreTextLineHere(paragraph: TextAlign::LEFT);
    $right = paintCoreTextLineHere(paragraph: TextAlign::RIGHT);
    $paragraph = $here['run'];

    expect($paragraph)->not->toBeNull()
        ->and($paragraph->library())->toBe('coretext')
        ->and($paragraph->width())->toBe(120.0)
        ->and($paragraph->align())->toBe(TextAlign::LEFT)
        ->and($paragraph->lines())->toBeGreaterThan(2)
        ->and($paragraph->ascent())->toBeGreaterThan(0.0)
        ->and($paragraph->height())->toBeGreaterThan($paragraph->lines() * 12.0)
        ->and($right['run']->lines())->toBe($paragraph->lines())
        ->and($here['painted'])->toBeTrue()
        ->and($right['painted'])->toBeTrue()
        ->and($here['log']->warnings())->toBe([]);

    $ink = coreTextParagraphInk($here['pixels'], $paragraph);
    $right_ink = coreTextParagraphInk($right['pixels'], $right['run']);

    // Each line's glyphs ink rows of their own, and a right-aligned line starts further in.
    expect($ink['inside'])->toBeGreaterThan(0)
        ->and($ink['outside'])->toBe(0)
        ->and($ink['rows'])->toBeGreaterThan($paragraph->lines() * 5)
        ->and($right_ink['outside'])->toBe(0)
        ->and($right_ink['left'])->toBeGreaterThan($ink['left']);
});

it('paints the paragraph through the thread and process routes as it paints it here', function () {
    $here = md5(paintCoreTextLineHere(paragraph: TextAlign::LEFT)['pixels']);

    // The thread route runs in a parallel\Runtime, which needs ext-parallel on a thread-safe PHP.
    $routes = extension_loaded('parallel') ? ['thread', 'process'] : ['process'];

    foreach ($routes as $route) {
        $run = WatchedScript::run(dirname(__DIR__).'/Fixtures/routed-text.php', [$route, 'paragraph'], 60.0);

        expect($run['timed_out'])->toBeFalse("The {$route} route hung.")
            ->and($run['result'])->toBe(['error' => null, 'pixels' => $here, 'ink' => true], $run['output']);
    }
});

it('sets no line when the font\'s file is not there, and says why', function () {
    $log = new RecordingLog();
    $text = new CoreTextText(makeCoreTextApp($log));

    expect($text->line('Hamburgefonstiv', new FontSource('/no/such/font.ttf'), 32.0))->toBeNull()
        ->and($log->logged('Font [/no/such/font.ttf] was not loaded: there is no file there.'))->toBeTrue()
        ->and($log->logged('Text was not set: Core Text refused it in font [/no/such/font.ttf] at size [32].'))->toBeTrue();
});

it('sets a variable font with its default face or the requested named instance', function () {
    $log = new RecordingLog();
    $text = new CoreTextText(makeCoreTextApp($log));
    $file = '/System/Library/Fonts/SFNS.ttf';

    // The named instances shipped with macOS vary. Measure the file's default face
    // and its first named descriptor directly, independently of FontSource selection.
    $url = NSURL::fileURLWithPath($file);
    $graphics = CGFont::createWithDataProvider(CGDataProvider::createWithURL($url));
    $default = CTFont::createWithGraphicsFont($graphics, 32.0, null, null);
    $first = CTFont::createWithFontDescriptor(CTFontManagerCreateFontDescriptorsFromURL($url)[0], 32.0, null);
    $api = new CoreTextFontsAPI();
    $sample = 'Hamburgefonstiv';

    foreach ([$default, $first] as $instance => $font) {
        $expected = $api->measure($api->createLine($font, $sample));
        $line = $text->line($sample, new FontSource($file, 0, [], $instance), 32.0);
        expect($line->advance())->toEqualWithDelta($expected['advance'], 0.001);
    }

    expect($log->warnings())->toBe([])
        ->and($text->line('Hamburgefonstiv', new FontSource($file, 0, [], 9999), 32.0))->toBeNull()
        ->and($text->line('Hamburgefonstiv', new FontSource('/System/Library/Fonts/Helvetica.ttc', 1, [], 1), 32.0))->toBeNull();
});

it('opens the app\'s font in core text as the app boots, before any line is set, and lets it go on close', function () {
    $log = new RecordingLog();
    makeCoreTextApp($log);
    $loader = FontLoading::driver('coretext');

    // A font loading driver with a font open refuses to go offline.
    expect($loader->takeOffline())->toBeFalse()
        ->and($log->logged('Core Text font library refused to go offline: a font is still open.'))->toBeTrue();

    Text::close();

    expect($loader->takeOffline())->toBeTrue();
});
