<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Voyager\Workflows\Runtimes\LoopRuntime;
use Surface\Drawing\PixelSurface;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Row;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Button;
use Surface\Toolkits\Views\Elements\Canvas;
use Surface\Toolkits\Views\Elements\Column;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\Menus\MenuMail;
use Surface\Contracts\Toolkits\Mail\Views\CanvasKeyPressed;
use Surface\Contracts\Toolkits\Mail\Windows\AlertAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;
use Surface\Contracts\Windowing\WindowOptions;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file, and the sheets on it. Its keys wait in the application's own queue, as
 * a keyboard's do. A key made from a code and given to sendEvent() instead has no characters until
 * something asks for them, and AppKit then finds no button for it: that is no key a person can press.
 */

class AppkitKeyedPage extends Component
{
    /** @var list<DialogAnswered|AlertAnswered> */
    public array $heard = [];

    public ?PixelSurface $surface = null;

    public function render(): Element
    {
        return Column::make()->with(
            Canvas::make($this->surface ??= new PixelSurface())->name('keys')->fill('both')->minSize('200 120')
                ->focusable()->onKeyPress(static fn () => null)->onText(static fn () => null),
        );
    }
}

class AppkitKeyedDialog extends Component
{
    public function render(): Element
    {
        return Column::make(10)->padding(20)->with(
            Label::make('Nothing here takes text'),
            Row::make(8)->with(
                Button::make('Cancel')->role('cancel'),
                Button::make('Start')->role('default')->onClick(fn () => $this->answerDialog('started')),
            ),
        );
    }
}

it('presses the default button of a dialog and of an alert with Return, over a canvas with the keyboard and under a menu bar with shortcuts', function () {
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
        expect($window->open(new WindowOptions(title: 'AppKit default button', width: 480, height: 320)))->toBeTrue();
        $native = $window->nativeWindow();
        $kit = $toolkitBridge->kit($window);
        $kit->setMenu(MenuBar::make(
            Menu::make('Go',
                Item::make('Open', 'go.open')->shortcut('Primary+Enter'),
                Item::make('Again', 'go.again')->shortcut('F5'),
                Item::make('Back', 'go.back')->shortcut('Primary+Backspace'),
            ),
        ));
        $navigator = new Navigator($app);
        $navigator->attach($kit);
        $navigator->render($page = new AppkitKeyedPage());

        $menu = [];
        $typed = 0;
        $loop->every(0.01, function () use ($toolkitBridge, $navigator, &$menu, &$typed): void {
            foreach ($toolkitBridge->mailbox()->drain() as $mail) {
                if ($mail instanceof MenuMail) {
                    $menu[] = $mail;
                } elseif ($mail instanceof PrimitiveMail) {
                    $typed += ($mail instanceof CanvasKeyPressed) ? 1 : 0;
                    $navigator->mountedView('main')?->dispatch($mail);
                }
            }
        }, 'mail');
        $until = static function (Closure $met, float $seconds = 3.0) use ($loop): bool {
            $end = microtime(true) + $seconds;
            $loop->until(static fn (): bool => $met() || microtime(true) > $end);

            return $met();
        };
        // Another application may take the keyboard at any time, and is asked for it back.
        $holds = static fn (NSWindow $one): bool => $until(static function () use ($application, $one): bool {
            if (!$application->isActive()) {
                $application->activateIgnoringOtherApps(true);
            }

            return $application->isActive() && $one->isKeyWindow();
        });
        $return = static function (NSWindow $to) use ($application, $holds): void {
            expect($holds($to))->toBeTrue('the window does not have the keyboard');
            $source = CGEventSource::create(CGEventSourceStateID::PRIVATE);

            foreach ([true, false] as $down) {
                $application->postEventAtStart(NSEvent::eventWithCGEvent(CGEvent::createKeyboardEvent($source, 36, $down)), false);
            }
        };

        $canvas = $kit->content()->children()[0]->find('keys');
        expect($holds($native))->toBeTrue(implode(' ', $log->records))
            ->and($canvas->focus())->toBeTrue()
            ->and($until(static fn (): bool => $canvas->focused()))->toBeTrue();

        // With no dialog, Return is the canvas's.
        $return($native);
        expect($until(static function () use (&$typed): bool { return $typed === 1; }))->toBeTrue('the canvas did not get Return');

        // A dialog with nothing in it to type in.
        $page->presentDialog(new AppkitKeyedDialog(), answered: function (DialogAnswered $answer) use ($page): void {
            $page->heard[] = $answer;
        });
        $return($native->attachedSheet());
        expect($until(static fn (): bool => $page->heard !== []))->toBeTrue('Return did not press the dialog\'s default button')
            ->and($page->heard)->toEqual([new DialogAnswered('main', false, 'started')])
            ->and($native->attachedSheet())->toBeNull()
            ->and($holds($native))->toBeTrue()
            ->and($canvas->focused())->toBeTrue('the canvas did not get the keyboard back');

        // An alert, whose buttons are AppKit's own.
        $page->heard = [];
        $page->alert(new Alert('Go on?', buttons: ['Go', 'Stay']), function (AlertAnswered $answer) use ($page): void {
            $page->heard[] = $answer;
        });
        expect($until(static fn (): bool => !is_null($native->attachedSheet())))->toBeTrue();
        $return($native->attachedSheet());
        expect($until(static fn (): bool => $page->heard !== []))->toBeTrue('Return did not press the alert\'s default button')
            ->and($page->heard)->toEqual([new AlertAnswered('main', 0)]);

        // Neither the canvas under them nor the menu bar over them had either.
        expect($typed)->toBe(1)
            ->and($menu)->toBe([])
            ->and($log->records)->toBe([]);
    } finally {
        $loop->forget('library');
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
