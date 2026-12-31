<?php

use Psr\Log\NullLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Voyager\Workflows\Runtimes\LoopRuntime;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Button;
use Surface\Toolkits\Views\Elements\Column;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Elements\TextInput;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\Windows\WindowMoved;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;
use Surface\Contracts\Windowing\WindowPlace;
use Surface\Contracts\Windowing\WindowOptions;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file, and a sheet on it: this test opens it and asserts everything on it.
 */

class AppkitPlacePage extends Component
{
    /** @var list<DialogAnswered> */
    public array $heard = [];

    /** @var list<string> */
    public array $escaped = [];

    public function render(): Element
    {
        return Column::make()->padding(20)->with(
            TextInput::make('typed')->name('path')->onCancel(function (): void { $this->escaped[] = 'path'; }),
        );
    }

    public function ask(): void
    {
        $this->presentDialog(new AppkitPlaceDialog(), answered: function (DialogAnswered $answer): void {
            $this->heard[] = $answer;
        });
    }
}

class AppkitPlaceDialog extends Component
{
    public function render(): Element
    {
        return Column::make(10)->padding(20)->with(
            TextInput::make()->name('name'),
            Button::make('Delete')->name('delete')->onClick(fn () => $this->answerDialog('deleted')),
            Button::make('Cancel')->name('cancel')->role('default-cancel'),
        );
    }
}

it('opens a window at a place and tells of its moves, and hears Escape in a field and in a dialog', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $app->registerInstance('log', new NullLogger());
    $loop = LoopRuntime::standalone()->loop();
    $app->registerInstance('event-loop', $loop);

    $windowBridge = new AppkitWindowBridge($app);
    $windowBridge->bringOnline();
    $loop->resource('library', $windowBridge->factoryResource($loop->descriptor()));
    $toolkitBridge = new AppkitToolkitBridge($app);
    $application = NSApplication::sharedApplication();
    $screen = NSScreen::screens()[0];
    $room = $screen->visibleFrame();
    $left = (int) $room->x + 60;
    $top = (int) ($screen->frame()->height - $room->y - $room->height) + 40;

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit place', width: 420, height: 260, place: new WindowPlace($left, $top))))->toBeTrue()
            ->and($window->place())->toEqual(new WindowPlace($left, $top));

        $native = $window->nativeWindow();
        $kit = $toolkitBridge->kit($window);
        $navigator = new Navigator($app);
        $navigator->attach($kit);
        $navigator->render($page = new AppkitPlacePage());
        expect($kit->datePattern('yMMMd'))->toContain('y')->toContain('d');

        $moves = [];
        $loop->every(0.01, function () use ($toolkitBridge, $navigator, &$moves): void {
            foreach ($toolkitBridge->mailbox()->drain() as $mail) {
                if ($mail instanceof PrimitiveMail) {
                    $navigator->mountedView('main')?->dispatch($mail);
                } elseif ($mail instanceof WindowMoved) {
                    $moves[] = [$mail->x, $mail->y];
                }
            }
        }, 'mail');
        $until = static function (Closure $met, float $seconds = 3.0) use ($loop): bool {
            $end = microtime(true) + $seconds;
            $loop->until(static fn (): bool => $met() || microtime(true) > $end);

            return $met();
        };
        $rests = static fn () => $until(static fn (): bool => false, 0.15);

        $rests();
        expect($moves)->toBe([]);
        $native->setFrameOrigin(new NSPoint($native->frame()->x + 30, $native->frame()->y - 20));
        expect($until(function () use (&$moves): bool { return $moves !== []; }))->toBeTrue()
            ->and(end($moves))->toBe([$left + 30, $top + 20]);

        // Escape, as the window a key is for hands it on.
        $escape = static function (NSWindow $for) use ($application): void {
            foreach ([NSEventType::KEY_DOWN, NSEventType::KEY_UP] as $type) {
                $application->postEventAtStart(NSEvent::keyEventWithTypeLocationModifierFlagsTimestampWindowNumberContextCharactersCharactersIgnoringModifiersIsARepeatKeyCode(
                    $type, new NSPoint(0, 0), 0, 0.0, $for->windowNumber(), null, "\x1b", "\x1b", false, 53,
                ), false);
            }
        };
        $field = $kit->content()->children()[0]->find('path');
        $native->makeFirstResponder($field->native());
        $escape($native);
        expect($until(fn (): bool => $page->escaped !== []))->toBeTrue()
            ->and($page->escaped)->toBe(['path'])
            ->and($field->native()->stringValue())->toBe('typed');

        // Once from the field that has the keyboard, and once with nothing in the sheet to take the key.
        foreach ([true, false] as $isTyped) {
            $page->heard = [];
            $page->ask();
            expect($until(fn (): bool => !is_null($native->attachedSheet())))->toBeTrue();
            $sheet = $native->attachedSheet();
            $rests();
            if (!$isTyped) {
                $sheet->makeFirstResponder(null);
            }
            $escape($sheet);
            expect($until(fn (): bool => $page->heard !== []))->toBeTrue()
                ->and($page->heard)->toEqual([new DialogAnswered('main', true)])
                ->and($until(fn (): bool => is_null($native->attachedSheet())))->toBeTrue();
        }
    } finally {
        $loop->forget('library');
        $windowBridge->forgetResource();
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
