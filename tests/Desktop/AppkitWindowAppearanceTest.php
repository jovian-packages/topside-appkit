<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Voyager\Workflows\Runtimes\LoopRuntime;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Column;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Toolkits\Mail\Windows\WindowAppearanceChanged;
use Surface\Contracts\Windowing\WindowOptions;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file, and a sheet on it. The system may be light or dark, so what is compared
 * is what the window was given.
 */

class AppkitPlainPage extends Component
{
    public function render(): Element
    {
        return Column::make(10)->padding(20)->with(Label::make('A line of text'));
    }
}

it('draws one window and the sheet on it light, then dark, then as the system is, and says when that changes', function () {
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
    $loop = LoopRuntime::standalone()->loop();
    $app->registerInstance('event-loop', $loop);

    $windowBridge = new AppkitWindowBridge($app);
    $windowBridge->bringOnline();
    $loop->resource('library', $windowBridge->factoryResource($loop->descriptor()));
    $toolkitBridge = new AppkitToolkitBridge($app);
    $application = NSApplication::sharedApplication();
    $applications = $application->appearance()?->name();

    $said = static fn (): array => array_map(
        static fn (WindowAppearanceChanged $mail): Appearance => $mail->shown,
        array_values(array_filter($toolkitBridge->mailbox()->drain(), static fn (object $mail): bool => $mail instanceof WindowAppearanceChanged)),
    );

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit appearance', width: 480, height: 320)))->toBeTrue();
        $native = $window->nativeWindow();
        $kit = $toolkitBridge->kit($window);
        $navigator = new Navigator($app);
        $navigator->attach($kit);
        $navigator->render($page = new AppkitPlainPage());

        expect($native->appearance())->toBeNull();

        $kit->setAppearance(Appearance::LIGHT);
        expect($kit->appearance())->toBe(Appearance::LIGHT)
            ->and($native->appearance()?->name())->toBe(NSAppearanceNameAqua)
            ->and($native->effectiveAppearance()->name())->toBe(NSAppearanceNameAqua)
            ->and($kit->shownAppearance())->toBe(Appearance::LIGHT);
        $toolkitBridge->mailbox()->drain();

        // A sheet opened now is light, and goes with the window while it is open.
        $page->presentDialog(new AppkitPlainPage());
        $end = microtime(true) + 3.0;
        $loop->until(static fn (): bool => !is_null($native->attachedSheet()) || microtime(true) > $end);
        $sheet = $native->attachedSheet();
        expect($sheet)->toBeInstanceOf(NSWindow::class)
            ->and($sheet->appearance())->toBeNull()
            ->and($sheet->effectiveAppearance()->name())->toBe(NSAppearanceNameAqua);

        $kit->setAppearance(Appearance::DARK);
        expect($kit->appearance())->toBe(Appearance::DARK)
            ->and($native->effectiveAppearance()->name())->toBe(NSAppearanceNameDarkAqua)
            ->and($sheet->effectiveAppearance()->name())->toBe(NSAppearanceNameDarkAqua)
            ->and($kit->shownAppearance())->toBe(Appearance::DARK)
            ->and($said())->toBe([Appearance::DARK]);

        $kit->dialog()->cancel();
        $kit->setAppearance(Appearance::SYSTEM);
        expect($kit->appearance())->toBe(Appearance::SYSTEM)
            ->and($native->appearance())->toBeNull()
            ->and($application->appearance()?->name())->toBe($applications)
            ->and($log->records)->toBe([]);

        // With none of its own the window goes by the application's, as it does by the system's, and AppKit
        // alone says so: the Kit is told nothing.
        $application->setAppearance(NSAppearance::appearanceNamed(NSAppearanceNameDarkAqua));
        $toolkitBridge->mailbox()->drain();
        $application->setAppearance(NSAppearance::appearanceNamed(NSAppearanceNameAqua));
        $end = microtime(true) + 3.0;
        $loop->until(static fn (): bool => $kit->shownAppearance() === Appearance::LIGHT || microtime(true) > $end);
        expect($said())->toBe([Appearance::LIGHT]);

        $application->setAppearance(NSAppearance::appearanceNamed(NSAppearanceNameDarkAqua));
        expect($kit->shownAppearance())->toBe(Appearance::DARK)
            ->and($said())->toBe([Appearance::DARK]);

        // Asked to come forward, it has the keyboard.
        $kit->bringForward();
        $end = microtime(true) + 3.0;
        $loop->until(static fn (): bool => $native->isKeyWindow() || microtime(true) > $end);
        expect($native->isKeyWindow())->toBeTrue()
            ->and($log->records)->toBe([]);
    } finally {
        $application->setAppearance(is_null($applications) ? null : NSAppearance::appearanceNamed($applications));
        $loop->forget('library');
        $windowBridge->forgetResource();
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
