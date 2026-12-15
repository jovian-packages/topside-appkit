<?php

use Psr\Log\AbstractLogger;
use Surface\Input\Input;
use Surface\Input\InputManager;
use Voyager\Config\Repository;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\Core\RenderedInstance;
use Voyager\IOPools\ResourceRegistry;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\Mail\KeyPressed;
use Surface\Contracts\Input\Mail\KeyReleased;
use Surface\Contracts\Input\Mail\TextEntered;
use Surface\Contracts\Input\Mail\PointerPressed;
use Surface\Contracts\Input\Mail\PointerReleased;
use Surface\Contracts\Windowing\WindowOptions;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Appkit\Input\AppkitInput;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * One real window in the whole file: the first test stages it and asserts everything on it. The other
 * tests open none.
 */

/**
 * A bridge over an application with config, a logger that keeps what it is given, an event loop that
 * keeps what is posted to it, and topside's input manager holding AppKit's driver.
 */
function inputAppkitBridge(array $input = []): AppkitWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['input' => $input]));
    $app->registerInstance('log', test()->log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    });

    $registry = new ResourceRegistry();
    $app->registerInstance('event-loop', test()->loop = new EventLoop(
        $registry,
        new LoopWaiter($registry, new StreamSelectWaiterBackend(), 5_000_000),
        new GuzzlePromiseEngine(),
    ));

    test()->posted = [];
    $bridge = test()->bridge = new AppkitWindowBridge($app);
    Input::make($app);
    $app->registerSingleton(InputManager::class, fn () => new InputManager($app));
    $app->make(InputManager::class)->extend('appkit', fn () => new AppkitInput($bridge));

    return $bridge;
}

/**
 * @return list<object>
 */
function appkitMail(string $class): array
{
    test()->posted = [...test()->posted, ...test()->loop->registry->mail()];

    return array_values(array_filter(test()->posted, fn (object $mail): bool => $mail instanceof $class));
}

/**
 * A key event for the window, as AppKit would make it for a person's press.
 */
function appkitKey(NSEventType $type, int $number, int $flags, string $characters, int $code): NSEvent
{
    return NSEvent::keyEventWithTypeLocationModifierFlagsTimestampWindowNumberContextCharactersCharactersIgnoringModifiersIsARepeatKeyCode(
        $type, new NSPoint(0, 0), $flags, 0.0, $number, null, $characters, strtolower($characters), false, $code,
    );
}

function appkitMouse(NSEventType $type, int $number, float $x, float $y): NSEvent
{
    return NSEvent::mouseEventWithTypeLocationModifierFlagsTimestampWindowNumberContextEventNumberClickCountPressure(
        $type, new NSPoint($x, $y), 0, 0.0, $number, null, 0, 1, 1.0,
    );
}

afterEach(function () {
    Input::close();
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('reads the keys, composed text and mouse of a staged AppKit window, and lets every event go on', function () {
    $bridge = inputAppkitBridge();
    $bridge->bringOnline();
    $window = $bridge->window('main')->queueSurface(new PixelSurface())->stage(new WindowOptions(width: 320, height: 240));
    $bridge->commit();
    $application = NSApplication::sharedApplication();
    $number = $window->number();
    $height = $window->contentHeight();

    expect($window->status())->toBe(ProvisioningStatus::STAGED, implode(' ', $this->log->records))
        ->and(Input::watch($window))->toBeTrue();

    // A modifier, then a key with it, as AppKit reports them: Shift only as a change of the modifiers.
    $application->sendEvent(appkitKey(NSEventType::FLAGS_CHANGED, $number, NSEventModifierFlags::SHIFT->value, '', 0x38));
    $application->sendEvent(appkitKey(NSEventType::KEY_DOWN, $number, NSEventModifierFlags::SHIFT->value, 'W', 13));

    expect(Input::keyboard('main')->heldKeys())->toBe([Key::SHIFT_LEFT, Key::KEY_W])
        ->and(appkitMail(KeyPressed::class))->toEqual([
            new KeyPressed('main', Key::SHIFT_LEFT, new Modifiers(shift: true), false),
            new KeyPressed('main', Key::KEY_W, new Modifiers(shift: true), false),
        ]);

    $application->sendEvent(appkitKey(NSEventType::KEY_UP, $number, NSEventModifierFlags::SHIFT->value, 'W', 13));
    $application->sendEvent(appkitKey(NSEventType::FLAGS_CHANGED, $number, 0, '', 0x38));

    expect(Input::keyboard('main')->heldKeys())->toBe([])
        ->and(appkitMail(KeyReleased::class))->toHaveCount(2)
        ->and(appkitMail(TextEntered::class))->toBe([]);

    // With text entry on, the window's view composes what is typed.
    expect(Input::textEntry('main', true))->toBeTrue();
    $application->sendEvent(appkitKey(NSEventType::KEY_DOWN, $number, 0, 'h', 4));
    $application->sendEvent(appkitKey(NSEventType::KEY_UP, $number, 0, 'h', 4));

    expect(appkitMail(TextEntered::class))->toEqual([new TextEntered('main', 'h')])
        ->and(Input::textEntry('main', false))->toBeTrue();

    $application->sendEvent(appkitKey(NSEventType::KEY_DOWN, $number, 0, 'i', 34));
    $application->sendEvent(appkitKey(NSEventType::KEY_UP, $number, 0, 'i', 34));

    expect(appkitMail(TextEntered::class))->toHaveCount(1);

    // AppKit's window positions count up from the bottom; topside's count down from the top.
    $application->sendEvent(appkitMouse(NSEventType::LEFT_MOUSE_DOWN, $number, 40.5, $height - 20.0));
    $application->sendEvent(appkitMouse(NSEventType::LEFT_MOUSE_UP, $number, 40.5, $height - 20.0));

    expect(appkitMail(PointerPressed::class))->toEqual([new PointerPressed('main', PointerButton::LEFT, 40.5, 20.0)])
        ->and(appkitMail(PointerReleased::class))->toEqual([new PointerReleased('main', PointerButton::LEFT, 40.5, 20.0)]);

    $window->close();

    expect(Input::keyboard('main'))->toBeNull();
});

it('refuses to watch the machine\'s keys, which AppKit reports only for its own windows', function () {
    inputAppkitBridge(['keyboard' => ['default' => 'appkit']]);

    expect(Input::watchMachine())->toBeFalse()
        ->and($this->log->records)->toContain("AppKit did not watch the machine's keys: AppKit reports them only for its own windows.");
});

it('reads game controllers only while AppKit is online, and lists none with none connected', function () {
    $bridge = inputAppkitBridge();

    expect(Input::open('appkit'))->toBeFalse()
        ->and($this->log->records)->toContain('AppKit did not read game controllers: it is not online.');

    $bridge->bringOnline();

    expect(Input::open('appkit'))->toBeTrue();

    $turns = 0;
    $this->loop->until(function () use (&$turns): bool {
        return $turns++ >= 2;
    });

    expect(Input::gamepads())->toBe([]);
});
