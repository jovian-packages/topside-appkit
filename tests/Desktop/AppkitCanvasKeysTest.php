<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\Views\CanvasBlurred;
use Surface\Contracts\Toolkits\Mail\Views\CanvasFocused;
use Surface\Contracts\Toolkits\Mail\Views\CanvasAttached;
use Surface\Contracts\Toolkits\Mail\Views\CanvasCommanded;
use Surface\Contracts\Toolkits\Mail\Views\CanvasKeyPressed;
use Surface\Contracts\Toolkits\Mail\Views\CanvasKeyReleased;
use Surface\Contracts\Toolkits\Mail\Views\CanvasTextEntered;
use Jovian\UIToolkits\Appkit\UI\AppkitCanvas;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file: this test opens it and asserts everything on it.
 */

/**
 * Sends the application a key event for the window, as AppKit makes one for a person's key.
 */
function canvasKey(NSEventType $type, NSWindow $window, Key $key, string $characters = '', int $flags = 0, bool $repeat = false): void
{
    $code = array_find(range(0, 127), fn (int $code): bool => Key::fromDarwin($code) === $key);

    NSApplication::sharedApplication()->sendEvent(NSEvent::keyEventWithTypeLocationModifierFlagsTimestampWindowNumberContextCharactersCharactersIgnoringModifiersIsARepeatKeyCode(
        $type, new NSPoint(0, 0), $flags, 0.0, $window->windowNumber(), null, $characters, $characters, $repeat, $code,
    ));
}

/**
 * Presses and lets go of the left button in the middle of a view.
 */
function canvasClick(NSWindow $window, NSView $view): void
{
    $rect = $view->convertRectToView($view->bounds(), null);

    foreach ([NSEventType::LEFT_MOUSE_DOWN, NSEventType::LEFT_MOUSE_UP] as $type) {
        NSApplication::sharedApplication()->sendEvent(NSEvent::mouseEventWithTypeLocationModifierFlagsTimestampWindowNumberContextEventNumberClickCountPressure(
            $type, new NSPoint($rect->x + $rect->width / 2, $rect->y + $rect->height / 2), 0, 0.0, $window->windowNumber(), null, 0, 1, 1.0,
        ));
    }
}

it('gives a canvas the focus by a click, by Tab and from code, and hands on its keys, text and commands', function () {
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
        expect($window->open(new WindowOptions(title: 'AppKit canvas keys', width: 480, height: 240)))->toBeTrue();
        $native = $window->nativeWindow();

        $row = $toolkitBridge->kit($window)->column('root')->row('pair');
        $fill = Style::empty()->withFill(Fill::BOTH)->withMinSize(new Size(120, 120));
        $row->setStyle($fill);

        /** @var AppkitCanvas $one */
        $one = $row->canvas('one', new PixelSurface());
        /** @var AppkitCanvas $two */
        $two = $row->canvas('two', new PixelSurface());
        /** @var AppkitCanvas $plain */
        $plain = $row->canvas('plain', new PixelSurface());

        $everything = [CanvasEvent::FOCUS, CanvasEvent::BLUR, CanvasEvent::KEY_PRESS, CanvasEvent::KEY_RELEASE, CanvasEvent::TEXT, CanvasEvent::COMMAND];
        $one->setStyle($fill)->listen(...$everything)->setFocusable(true);
        // This one wants keys alone.
        $two->setStyle($fill)->listen(CanvasEvent::FOCUS, CanvasEvent::BLUR, CanvasEvent::KEY_PRESS)->setFocusable(true);
        $plain->setStyle($fill);

        // Asked for before the canvas is in the window, the focus is taken as it is attached.
        expect($one->focus())->toBeTrue();

        // A click in a window that is not key only brings it forward.
        for ($tries = 0; $tries < 150 && !($one->drawable() && $two->drawable() && $plain->drawable() && $native->isKeyWindow()); $tries++) {
            $windowBridge->commit(0.02);
        }

        $drain = fn (): array => array_values(array_filter(
            $toolkitBridge->mailbox()->drain(),
            static fn (object $mail): bool => ($mail instanceof PrimitiveMail) && !($mail instanceof CanvasAttached),
        ));
        // A view's input context is active from the turn after it took the focus, as it is by the time a person types.
        $turn = function () use ($windowBridge): void {
            for ($passes = 0; $passes < 5; $passes++) {
                $windowBridge->commit(0.02);
            }
        };
        $of = static fn (AppkitCanvas $canvas): array => ['main', $canvas->path(), $canvas->uuid()];

        expect($native->isKeyWindow())->toBeTrue(implode(' ', $log->records))
            ->and($drain())->toEqual([new CanvasFocused(...$of($one))])
            ->and($native->firstResponder()->isEqual($one->native()))->toBeTrue()
            ->and($plain->native()->acceptsFirstResponder())->toBeFalse();

        // A click moves it to the canvas clicked; one on a canvas that takes no focus leaves it where it is.
        canvasClick($native, $two->native());

        expect($drain())->toEqual([new CanvasBlurred(...$of($one)), new CanvasFocused(...$of($two))])
            ->and($two->focused())->toBeTrue();

        canvasClick($native, $plain->native());

        expect($drain())->toBe([]);

        // A view placed in a canvas, as a painter places its own, is what the press lands on: the canvas gets the keyboard all the same.
        $inside = NSView::initWithFrame($one->native()->bounds());
        $one->native()->addSubview($inside);
        canvasClick($native, $one->native());

        $middle = $inside->convertRectToView($inside->bounds(), null);

        expect($native->contentView()->hitTest(new NSPoint($middle->x + $middle->width / 2, $middle->y + $middle->height / 2))->isEqual($inside))->toBeTrue()
            ->and($drain())->toEqual([new CanvasBlurred(...$of($two)), new CanvasFocused(...$of($one))]);

        $inside->removeFromSuperview();
        canvasClick($native, $two->native());

        expect($drain())->toEqual([new CanvasBlurred(...$of($one)), new CanvasFocused(...$of($two))]);
        $turn();

        // Tab moves it on, from a canvas that wants only keys as well, and Shift-Tab moves it back.
        canvasKey(NSEventType::KEY_DOWN, $native, Key::TAB, "\t");

        expect($one->focused())->toBeTrue()
            ->and($drain())->toEqual([
                new CanvasKeyPressed(...[...$of($two), Key::TAB, new Modifiers(), false]),
                new CanvasBlurred(...$of($two)),
                new CanvasFocused(...$of($one)),
            ]);

        $turn();
        canvasKey(NSEventType::KEY_DOWN, $native, Key::TAB, "\u{19}", NSEventModifierFlags::SHIFT->value);

        expect($two->focused())->toBeTrue()
            ->and($one->focus())->toBeTrue()
            ->and($two->focused())->toBeFalse();
        $turn();
        $drain();

        // A canvas that takes Tab is told of it and keeps the focus.
        $one->setTakesTab(true);
        canvasKey(NSEventType::KEY_DOWN, $native, Key::TAB, "\t");
        canvasKey(NSEventType::KEY_UP, $native, Key::TAB, "\t");

        expect($one->focused())->toBeTrue()
            ->and($drain())->toEqual([
                new CanvasKeyPressed(...[...$of($one), Key::TAB, new Modifiers(), false]),
                new CanvasCommanded(...[...$of($one), TextCommand::TAB, null]),
                new CanvasKeyReleased(...[...$of($one), Key::TAB, new Modifiers()]),
            ]);

        // A modifier key, an arrow with it held down until it repeats, and their release.
        $shift = NSEventModifierFlags::SHIFT->value;
        $arrow = $shift | NSEventModifierFlags::NUMERIC_PAD->value | NSEventModifierFlags::FUNCTION->value;
        canvasKey(NSEventType::FLAGS_CHANGED, $native, Key::SHIFT_LEFT, '', $shift);
        canvasKey(NSEventType::KEY_DOWN, $native, Key::ARROW_LEFT, "\u{F702}", $arrow);
        canvasKey(NSEventType::KEY_DOWN, $native, Key::ARROW_LEFT, "\u{F702}", $arrow, true);
        canvasKey(NSEventType::KEY_UP, $native, Key::ARROW_LEFT, "\u{F702}", $arrow);
        canvasKey(NSEventType::FLAGS_CHANGED, $native, Key::SHIFT_LEFT);

        $shifted = new Modifiers(shift: true);
        expect($drain())->toEqual([
            new CanvasKeyPressed(...[...$of($one), Key::SHIFT_LEFT, $shifted, false]),
            new CanvasKeyPressed(...[...$of($one), Key::ARROW_LEFT, $shifted, false]),
            new CanvasCommanded(...[...$of($one), TextCommand::SELECT, TextMotion::LEFT]),
            new CanvasKeyPressed(...[...$of($one), Key::ARROW_LEFT, $shifted, true]),
            new CanvasCommanded(...[...$of($one), TextCommand::SELECT, TextMotion::LEFT]),
            new CanvasKeyReleased(...[...$of($one), Key::ARROW_LEFT, $shifted]),
            new CanvasKeyReleased(...[...$of($one), Key::SHIFT_LEFT, new Modifiers()]),
        ]);

        // A letter is text after its key. Which letter is the keyboard layout's.
        canvasKey(NSEventType::KEY_DOWN, $native, Key::KEY_H, 'h');
        canvasKey(NSEventType::KEY_UP, $native, Key::KEY_H, 'h');
        $typed = $drain();

        expect(array_map(fn (object $mail): string => $mail::class, $typed))->toBe([CanvasKeyPressed::class, CanvasTextEntered::class, CanvasKeyReleased::class])
            ->and(mb_strlen($typed[1]->text))->toBe(1);

        // A canvas that wants only keys gets no text of them.
        $two->focus();
        $turn();
        $drain();
        canvasKey(NSEventType::KEY_DOWN, $native, Key::KEY_H, 'h');

        expect($drain())->toEqual([new CanvasKeyPressed(...[...$of($two), Key::KEY_H, new Modifiers(), false])]);

        // A key let go while Command is held, which AppKit keeps from the view, is still released.
        $one->focus();
        $turn();
        $drain();
        $command = NSEventModifierFlags::COMMAND->value;
        canvasKey(NSEventType::KEY_DOWN, $native, Key::ARROW_RIGHT, "\u{F703}");
        canvasKey(NSEventType::KEY_UP, $native, Key::ARROW_RIGHT, "\u{F703}", $command);

        expect(array_values(array_filter($drain(), fn (object $mail): bool => $mail instanceof CanvasKeyReleased)))
            ->toEqual([new CanvasKeyReleased(...[...$of($one), Key::ARROW_RIGHT, new Modifiers(meta: true)])]);

        // Disabled, it gives the focus up and takes no click; removed, it posts nothing more.
        $one->setEnabled(false);

        expect($one->focused())->toBeFalse()
            ->and($drain())->toEqual([new CanvasBlurred(...$of($one))])
            ->and($one->native()->acceptsFirstResponder())->toBeFalse();

        $two->focus();
        $drain();
        $view = $two->native();
        $two->remove();

        expect($native->firstResponder()->isEqual($view))->toBeFalse()
            ->and($view->acceptsFirstResponder())->toBeFalse()
            ->and($drain())->toBe([])
            ->and($log->records)->toBe([]);
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
