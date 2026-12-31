<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Voyager\Workflows\Runtimes\LoopRuntime;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Row;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Button;
use Surface\Toolkits\Views\Elements\Column;
use Surface\Toolkits\Views\Elements\Spacer;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Elements\Checkbox;
use Surface\Toolkits\Views\Elements\TextInput;
use Surface\Toolkits\Views\Elements\RadioGroup;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\Windows\AlertAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;
use Surface\Contracts\Windowing\WindowOptions;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file, and the sheets on it: this test opens it and asserts everything on it.
 */

class AppkitDialogPage extends Component
{
    /** @var list<DialogAnswered> */
    public array $heard = [];

    public function render(): Element
    {
        return Column::make()->padding(20)->with(
            Label::make('The window under the dialog'),
            TextInput::make()->name('under'),
        );
    }

    public function ask(AppkitDialogOptions $view): AppkitDialogOptions
    {
        $this->presentDialog($view, answered: function (DialogAnswered $answer): void {
            $this->heard[] = $answer;
        });

        return $view;
    }
}

class AppkitDialogOptions extends Component
{
    public int $way = 0;

    public bool $deep = false;

    public string $name = '';

    public ?string $more = null;

    public function render(): Element
    {
        return Column::make(10)->padding(20)->with(
            RadioGroup::make(['By size', 'By date', 'By content', 'Not now'], $this->way)->name('way')->disabledOptions([3])
                ->onChange(function (int $index): void { $this->way = $index; }),
            RadioGroup::make(['Left', 'Right'], 1, true)->name('side'),
            Checkbox::make('Deep', $this->deep)->name('deep')->onChange(function (bool $on): void { $this->deep = $on; }),
            Checkbox::make('Deeper')->name('deeper')->enabled($this->deep),
            TextInput::make($this->name)->name('name')->onChange(function (string $name): void { $this->name = $name; }),
            is_null($this->more) ? null : Label::make($this->more)->name('more'),
            Row::make(8)->fill('horizontal')->name('buttons')->with(
                Spacer::make(),
                Button::make('Cancel')->name('cancel')->role('cancel'),
                Button::make('Start')->name('start')->role('default')->onClick(function (): void {
                    $this->answerDialog([$this->way, $this->deep, $this->name]);
                }),
            ),
        );
    }
}

it('shows a view as a sheet, with the loop turning, and is answered once by its buttons and both keys', function () {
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

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit dialog', width: 520, height: 380)))->toBeTrue();
        $native = $window->nativeWindow();
        $kit = $toolkitBridge->kit($window);
        $navigator = new Navigator($app);
        $navigator->attach($kit);
        $navigator->render($page = new AppkitDialogPage());

        // The loop alone runs from here. Each turn, what was posted goes to the window's view, as an
        // application's signals take it there, and the rest is kept.
        $turns = 0;
        $rest = [];
        $loop->every(0.01, function () use ($toolkitBridge, $navigator, &$turns, &$rest): void {
            $turns++;
            foreach ($toolkitBridge->mailbox()->drain() as $mail) {
                if ($mail instanceof PrimitiveMail) {
                    $navigator->mountedView('main')?->dispatch($mail);
                } elseif ($mail instanceof DialogAnswered || $mail instanceof AlertAnswered || $mail instanceof WindowClosed) {
                    $rest[] = $mail;
                }
            }
        }, 'mail');
        $until = static function (Closure $met, float $seconds = 3.0) use ($loop): bool {
            $end = microtime(true) + $seconds;
            $loop->until(static fn (): bool => $met() || microtime(true) > $end);

            return $met();
        };
        $rests = static fn () => $until(static fn (): bool => false, 0.15);

        // Whether a window has the keyboard. Another application may take it at any time, and is asked for it back.
        $holds = static fn (NSWindow $one): bool => $until(static function () use ($application, $one): bool {
            if (!$application->isActive()) {
                $application->activateIgnoringOtherApps(true);
            }

            return $application->isActive() && $one->isKeyWindow();
        });

        // A key as a keyboard's, through the application's own queue, for whatever has the keyboard.
        $post = static function (int $code) use ($application): void {
            $source = CGEventSource::create(CGEventSourceStateID::PRIVATE);
            foreach ([true, false] as $down) {
                $application->postEventAtStart(NSEvent::eventWithCGEvent(CGEvent::createKeyboardEvent($source, $code, $down)), false);
            }
        };
        $key = static function (int $code) use ($native, $holds, $post): void {
            expect($holds($native->attachedSheet()))->toBeTrue('the sheet does not have the keyboard');
            $post($code);
        };
        $click = static function (NSView $view) use ($application): void {
            $rect = $view->convertRectToView($view->bounds(), null);
            foreach ([NSEventType::LEFT_MOUSE_DOWN, NSEventType::LEFT_MOUSE_UP] as $type) {
                $application->postEventAtStart(NSEvent::mouseEventWithTypeLocationModifierFlagsTimestampWindowNumberContextEventNumberClickCountPressure(
                    $type, new NSPoint($rect->x + min(10.0, $rect->width / 2), $rect->y + $rect->height / 2), 0, 0.0, $view->window()->windowNumber(), null, 0, 1, 1.0,
                ), false);
            }
        };
        $part = static fn (string $name) => $kit->dialog()->content()->children()[0]->find($name);
        $states = static fn (string $name): array => array_map(static fn (NSButton $one): bool => $one->state() === NSControlStateValue::ON, $part($name)->buttons());
        $open = static function () use ($page, $native, $holds): AppkitDialogOptions {
            $view = $page->ask(new AppkitDialogOptions());
            expect($holds($native->attachedSheet()))->toBeTrue('the sheet did not become key');

            return $view;
        };

        expect($holds($native))->toBeTrue(implode(' ', $log->records));

        // An alert on the window itself. Answered, the window has the keyboard without being clicked, and a
        // key reaches the field that had it.
        $under = $kit->content()->children()[0]->find('under')->native();
        $native->makeFirstResponder($under);
        $answered = null;
        $page->alert(new Alert('Sure?', buttons: ['Yes', 'No']), static function (AlertAnswered $answer) use (&$answered): void {
            $answered = $answer;
        });
        expect($until(static fn (): bool => !is_null($native->attachedSheet())))->toBeTrue();
        $key(36);
        expect($until(static function () use (&$answered, $native): bool {
            return !is_null($answered) && is_null($native->attachedSheet());
        }))->toBeTrue('Return answered no alert')
            ->and($answered->button)->toBe(0)
            ->and($until($native->isKeyWindow(...)))->toBeTrue('the window did not get the keyboard back from the alert');
        $post(0);
        expect($until(static fn (): bool => $under->stringValue() === 'a'))->toBeTrue('a key reached nothing after the alert');
        $rests();
        $rest = [];

        // The call comes back with the sheet up and nobody answered.
        $view = $page->ask(new AppkitDialogOptions());
        $sheet = $native->attachedSheet();
        expect($sheet)->not->toBeNull()
            ->and($sheet->isVisible())->toBeTrue()
            ->and($page->heard)->toBe([]);

        $turns = 0;
        expect($until(static function () use (&$turns): bool { return $turns >= 10; }))->toBeTrue()
            ->and($holds($sheet))->toBeTrue('the sheet did not become key');

        // Sized by its content, with nothing stretched to fill a screen, and the focus in the text field.
        $size = $sheet->contentView()->bounds();
        expect($size->width)->toBeGreaterThan(100.0)->toBeLessThan(500.0)
            ->and($size->height)->toBeGreaterThan(120.0)->toBeLessThan(500.0)
            ->and($sheet->firstResponder())->toBeInstanceOf(NSTextView::class)
            ->and($sheet->firstResponder()->delegate()->isEqual($part('name')->native()))->toBeTrue()
            ->and($part('name')->focused())->toBeTrue();

        // One selected in each group, whatever happens in the other, and none that is disabled.
        expect($states('way'))->toBe([true, false, false, false]);
        $click($part('way')->buttons()[2]);
        expect($until(static fn (): bool => $view->way === 2))->toBeTrue()
            ->and($states('way'))->toBe([false, false, true, false])
            ->and($states('side'))->toBe([false, true]);
        $click($part('way')->buttons()[3]);
        $rests();
        expect($view->way)->toBe(2)
            ->and($states('way'))->toBe([false, false, true, false])
            ->and($part('way')->buttons()[3]->isEnabled())->toBeFalse();
        $part('way')->setSelected(1);
        expect($states('way'))->toBe([false, true, false, false]);
        $part('way')->setSelected(2);

        // A control enables another, and a line that comes makes the sheet taller. One that goes, as it was.
        expect($part('deeper')->native()->isEnabled())->toBeFalse();
        $click($part('deep')->native());
        expect($until(static fn (): bool => $part('deeper')->native()->isEnabled()))->toBeTrue();
        $view->more = 'A line that was not there before';
        $view->refresh();
        $rests();
        expect($sheet->contentView()->bounds()->height)->toBeGreaterThan($size->height + 10.0);
        $view->more = null;
        $view->refresh();
        $rests();
        expect($sheet->contentView()->bounds()->height)->toBe($size->height);

        // Return, with the focus in the text field.
        $sheet->makeFirstResponder($part('name')->native());
        $rest = [];
        $key(36);
        $answer = new DialogAnswered('main', false, [2, true, '']);
        expect($until(static fn (): bool => $page->heard !== []))->toBeTrue('Return in the field answered nothing');
        $rests();
        expect($page->heard)->toEqual([$answer])
            ->and($rest)->toEqual([$answer])
            ->and($native->attachedSheet())->toBeNull()
            ->and($sheet->isVisible())->toBeFalse()
            ->and($kit->dialog())->toBeNull()
            ->and($holds($native))->toBeTrue('the window did not get the keyboard back');

        // Return with the focus nowhere, Escape there, and Escape in the text field.
        foreach ([[36, false, false], [53, false, true], [53, true, true]] as [$code, $inField, $cancelled]) {
            $page->heard = [];
            $open();
            $native->attachedSheet()->makeFirstResponder($inField ? $part('name')->native() : null);
            $key($code);
            expect($until(static fn (): bool => $page->heard !== []))->toBeTrue("key {$code} answered nothing, in the field: ".json_encode($inField));
            $rests();
            expect($page->heard)->toHaveCount(1)
                ->and($page->heard[0]->cancelled)->toBe($cancelled)
                ->and($native->attachedSheet())->toBeNull();
        }

        // An alert stands over the dialog, whose view answers from it.
        $page->heard = [];
        $view = $open();
        $sheet = $native->attachedSheet();
        $seen = false;
        $view->alert(new Alert('Noted'), static function () use (&$seen): void {
            $seen = true;
        });
        expect($until(static fn (): bool => !is_null($sheet->attachedSheet())))->toBeTrue();
        $sheet->endSheetReturnCode($sheet->attachedSheet(), NSAlertFirstButtonReturn);
        expect($until(static function () use (&$seen, $sheet): bool {
            return $seen && is_null($sheet->attachedSheet());
        }))->toBeTrue()
            ->and($until($sheet->isKeyWindow(...)))->toBeTrue('the dialog did not get the keyboard back from the alert');
        $view->alert(new Alert('Really?', buttons: ['Yes', 'No']), static fn (AlertAnswered $answer) => $view->answerDialog($answer->button));
        expect($until(static fn (): bool => !is_null($sheet->attachedSheet())))->toBeTrue()
            ->and($native->attachedSheet()->isEqual($sheet))->toBeTrue();
        $sheet->endSheetReturnCode($sheet->attachedSheet(), NSAlertFirstButtonReturn + 1);
        expect($until(static fn (): bool => $page->heard !== []))->toBeTrue()
            ->and($page->heard)->toEqual([new DialogAnswered('main', false, 1)])
            ->and($sheet->isVisible())->toBeFalse();
        $rests();

        // The window closed under a dialog takes it along, and nothing is said of it.
        $page->heard = [];
        $rest = [];
        $open();
        $sheet = $native->attachedSheet();
        $window->close();
        $rests();
        expect($sheet->isVisible())->toBeFalse()
            ->and($window->nativeWindow())->toBeNull()
            ->and($page->heard)->toBe([])
            ->and($rest)->toEqual([new WindowClosed('main')])
            ->and($log->records)->toBe([]);
    } finally {
        $loop->forget('library');
        $windowBridge->forgetResource();
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
