<?php

namespace Jovian\UIToolkits\Appkit\Input;

use NSEvent;
use WeakMap;
use NSObject;
use NSEventMask;
use NSEventType;
use GCController;
use GCControllerButtonInput;
use NSEventModifierFlags;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\GamepadAxis;
use Surface\Contracts\Input\PointerSink;
use Surface\Contracts\Input\KeyboardSink;
use Surface\Contracts\Input\GamepadButton;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\ReadsGamepads;
use Surface\Contracts\Input\GamepadSnapshot;
use Surface\Contracts\Input\WatchesPointers;
use Surface\Contracts\Input\WatchesKeyboards;
use Surface\Contracts\Windowing\NativeWindow;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindow;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/**
 * AppKit's input driver. One local monitor sees each key, modifier and mouse event the application
 * dispatches, as the bridge's commit sends them, and hands it to the sink of the window it names;
 * every event goes on to AppKit unchanged. Text comes from a staged window's own view, which composes
 * it. Game controllers are read as state while AppKit is online, since its run loop is what updates them.
 */
class AppkitInput implements WatchesKeyboards, WatchesPointers, ReadsGamepads
{
    /**
     * @var array<int, array{window: AppkitWindow, keyboard: ?KeyboardSink, pointer: ?PointerSink, modifiers: array<string, Key>, buttons: array<string, PointerButton>}>
     *      by window number; modifiers and buttons are those this driver has said went down and not up
     */
    protected array $watched = [];

    /** @var array<int, string> each connected controller's id, by its address */
    protected array $controllers = [];

    protected int $controllersMade = 0;

    /** @var WeakMap<AppkitWindow, true> the windows whose focus this driver follows */
    protected WeakMap $following;

    protected ?NSObject $monitor = null;

    protected bool $connected = false;

    public function __construct(
        protected AppkitWindowBridge $bridge,
    ) {
        $this->following = new WeakMap();
    }

    public function watchKeyboard(?NativeWindow $window, KeyboardSink $sink): bool
    {
        return $this->watch($window, 'keys', 'keyboard', $sink);
    }

    public function unwatchKeyboard(?NativeWindow $window): void
    {
        if($window instanceof AppkitWindow)
        {
            $window->textEntry(null);
        }

        $this->unwatch($window, 'keyboard');
    }

    public function textEntry(?NativeWindow $window, bool $on): bool
    {
        $number = ($window instanceof AppkitWindow) ? $window->number() : 0;
        $keyboard = $this->watched[$number]['keyboard'] ?? null;

        return $keyboard && $window->textEntry($on ? fn(string $text) => $keyboard->text($text) : null);
    }

    public function watchPointer(?NativeWindow $window, PointerSink $sink): bool
    {
        return $this->watch($window, 'mouse', 'pointer', $sink);
    }

    public function unwatchPointer(?NativeWindow $window): void
    {
        $this->unwatch($window, 'pointer');
    }

    /**
     * Refused while AppKit is offline: a controller's values update on the run loop, which the bridge
     * turns once it is online.
     */
    public function connect(): bool
    {
        $this->connected = $this->bridge->online();

        if(!$this->connected)
        {
            $this->bridge->logFailure('AppKit did not read game controllers: it is not online.');
        }

        return $this->connected;
    }

    public function disconnect(): void
    {
        $this->connected = false;
    }

    /**
     * Each controller GameController lists with a full or a micro gamepad profile. A stick's y reads
     * +1 pushed up there, so it is turned over.
     */
    public function snapshots(): array
    {
        $results = [];
        $listed = [];

        foreach(($this->connected && $this->bridge->online()) ? GCController::controllers() : [] as $controller)
        {
            // An id is given each controller as it comes and kept while it is listed, so a controller
            // made later at the address of one that went is a controller of its own.
            $address = $controller->pointer();
            $id = $listed[$address] = $this->controllers[$address] ?? 'appkit-'.(++$this->controllersMade);
            $name = $controller->vendorName() ?? $id;
            $extended = $controller->extendedGamepad();
            $micro = $extended ? null : $controller->microGamepad();

            if($extended)
            {
                $results[] = new GamepadSnapshot($id, $name, [
                    GamepadButton::SOUTH->value => $extended->buttonA()->isPressed(),
                    GamepadButton::EAST->value => $extended->buttonB()->isPressed(),
                    GamepadButton::WEST->value => $extended->buttonX()->isPressed(),
                    GamepadButton::NORTH->value => $extended->buttonY()->isPressed(),
                    GamepadButton::BACK->value => $this->pressed($extended->buttonOptions()),
                    GamepadButton::GUIDE->value => $this->pressed($extended->buttonHome()),
                    GamepadButton::START->value => $extended->buttonMenu()->isPressed(),
                    GamepadButton::LEFT_STICK->value => $this->pressed($extended->leftThumbstickButton()),
                    GamepadButton::RIGHT_STICK->value => $this->pressed($extended->rightThumbstickButton()),
                    GamepadButton::LEFT_SHOULDER->value => $extended->leftShoulder()->isPressed(),
                    GamepadButton::RIGHT_SHOULDER->value => $extended->rightShoulder()->isPressed(),
                    GamepadButton::DPAD_UP->value => $extended->dpad()->up()->isPressed(),
                    GamepadButton::DPAD_DOWN->value => $extended->dpad()->down()->isPressed(),
                    GamepadButton::DPAD_LEFT->value => $extended->dpad()->left()->isPressed(),
                    GamepadButton::DPAD_RIGHT->value => $extended->dpad()->right()->isPressed(),
                ], [
                    GamepadAxis::LEFT_X->value => $extended->leftThumbstick()->xAxis()->value(),
                    GamepadAxis::LEFT_Y->value => -$extended->leftThumbstick()->yAxis()->value(),
                    GamepadAxis::RIGHT_X->value => $extended->rightThumbstick()->xAxis()->value(),
                    GamepadAxis::RIGHT_Y->value => -$extended->rightThumbstick()->yAxis()->value(),
                    GamepadAxis::LEFT_TRIGGER->value => $extended->leftTrigger()->value(),
                    GamepadAxis::RIGHT_TRIGGER->value => $extended->rightTrigger()->value(),
                ]);
            }
            elseif($micro)
            {
                $results[] = new GamepadSnapshot($id, $name, [
                    GamepadButton::SOUTH->value => $micro->buttonA()->isPressed(),
                    GamepadButton::WEST->value => $micro->buttonX()->isPressed(),
                    GamepadButton::START->value => $micro->buttonMenu()->isPressed(),
                    GamepadButton::DPAD_UP->value => $micro->dpad()->up()->isPressed(),
                    GamepadButton::DPAD_DOWN->value => $micro->dpad()->down()->isPressed(),
                    GamepadButton::DPAD_LEFT->value => $micro->dpad()->left()->isPressed(),
                    GamepadButton::DPAD_RIGHT->value => $micro->dpad()->right()->isPressed(),
                ], [
                    GamepadAxis::LEFT_X->value => $micro->dpad()->xAxis()->value(),
                    GamepadAxis::LEFT_Y->value => -$micro->dpad()->yAxis()->value(),
                ]);
            }
        }

        $this->controllers = $listed;

        return $results;
    }

    /**
     * Hands an event the application dispatched to the sink of the window it names.
     */
    public function take(NSEvent $event): void
    {
        $watched = $this->watched[$event->windowNumber()] ?? null;
        $type = $event->type();
        $type = ($type instanceof NSEventType) ? $type : NSEventType::tryFrom($type);

        if($watched)
        {
            $this->letGoOfButtonsUp($event->windowNumber());
        }

        match(true) {
            is_null($watched) || is_null($type) => null,
            in_array($type, [NSEventType::KEY_DOWN, NSEventType::KEY_UP], true) => $this->key($event, $type == NSEventType::KEY_DOWN),
            $type == NSEventType::FLAGS_CHANGED => $this->modifier($event),
            $type == NSEventType::SCROLL_WHEEL => $this->scroll($event),
            default => $this->mouse($event, $type),
        };
    }

    protected function watch(?NativeWindow $window, string $device, string $kind, object $sink): bool
    {
        $number = (($window instanceof AppkitWindow) && ($window->bridge() === $this->bridge)) ? $window->number() : 0;

        if($number <= 0)
        {
            $this->bridge->logFailure(is_null($window)
                ? "AppKit did not watch the machine's {$device}: AppKit reports them only for its own windows."
                : "AppKit did not watch the {$device} of window [{$window->name()}]: it is not up.");
        }
        else
        {
            $this->watched[$number] ??= ['window' => $window, 'keyboard' => null, 'pointer' => null, 'modifiers' => [], 'buttons' => []];
            $this->watched[$number][$kind] = $sink;
            $this->follow($window);
            $this->monitor ??= NSEvent::addLocalMonitorForEventsMatchingMaskHandler($this->mask(), function(NSEvent $event): NSEvent {
                $this->take($event);

                return $event;
            });
        }

        return $number > 0;
    }

    /**
     * Forgets the modifiers and buttons a window held each time it loses focus: what is let go while
     * another window has the focus is reported to that one, and topside lets go of them for this one.
     */
    protected function follow(AppkitWindow $window): void
    {
        if(!isset($this->following[$window]))
        {
            $this->following[$window] = true;

            // The window's number is read as it loses focus: a window closed and shown again is numbered anew.
            $window->onFocusChanged(function(bool $focused) use ($window): void {
                $number = $window->number();

                if(!$focused && (($this->watched[$number]['window'] ?? null) === $window))
                {
                    $this->watched[$number]['modifiers'] = [];
                    $this->watched[$number]['buttons'] = [];
                }
            });
        }
    }

    /**
     * Lets go of each button this driver said went down and the mouse no longer holds. A control
     * tracking the mouse after its press, a button or a scroller or the window's own title bar,
     * takes the release in a loop of its own, which the monitor does not see.
     */
    protected function letGoOfButtonsUp(int $number): void
    {
        $down = NSEvent::pressedMouseButtons();

        foreach($this->watched[$number]['buttons'] as $value => $button)
        {
            $bit = match($button) {
                PointerButton::LEFT => 0,
                PointerButton::RIGHT => 1,
                PointerButton::MIDDLE => 2,
                PointerButton::BACK => 3,
                PointerButton::FORWARD => 4,
            };

            if(($down & (1 << $bit)) == 0)
            {
                unset($this->watched[$number]['buttons'][$value]);
                $this->watched[$number]['pointer']?->button($button, false);
            }
        }
    }

    protected function unwatch(?NativeWindow $window, string $kind): void
    {
        $number = ($window instanceof AppkitWindow) ? $window->number() : 0;

        if(($number > 0) && isset($this->watched[$number]))
        {
            $this->watched[$number][$kind] = null;

            if(is_null($this->watched[$number]['keyboard']) && is_null($this->watched[$number]['pointer']))
            {
                unset($this->watched[$number]);
            }
        }

        if(($this->watched === []) && $this->monitor)
        {
            NSEvent::removeMonitor($this->monitor);
            $this->monitor = null;
        }
    }

    protected function key(NSEvent $event, bool $down): void
    {
        $key = Key::fromDarwin($event->keyCode());

        if($key)
        {
            $this->watched[$event->windowNumber()]['keyboard']?->key($key, $down, $this->modifiers($event), $event->isARepeat());
        }
    }

    /**
     * A modifier key went down or up: AppKit says only that the modifiers changed. The key is let go
     * when it was held, and went down when its modifier is now on. Caps Lock reports each press as a
     * change of the lock, so it is a press and a release.
     */
    protected function modifier(NSEvent $event): void
    {
        $number = $event->windowNumber();
        $key = Key::fromDarwin($event->keyCode());
        $keyboard = $this->watched[$number]['keyboard'] ?? null;
        $flags = $event->modifierFlags();
        $family = match($key) {
            Key::SHIFT_LEFT, Key::SHIFT_RIGHT => NSEventModifierFlags::SHIFT,
            Key::CONTROL_LEFT, Key::CONTROL_RIGHT => NSEventModifierFlags::CONTROL,
            Key::ALT_LEFT, Key::ALT_RIGHT => NSEventModifierFlags::OPTION,
            Key::META_LEFT, Key::META_RIGHT => NSEventModifierFlags::COMMAND,
            default => null,
        };

        if($keyboard && ($key == Key::CAPS_LOCK))
        {
            $keyboard->key($key, true, $this->modifiers($event), false);
            $keyboard->key($key, false, $this->modifiers($event));
        }
        elseif($keyboard && $family && isset($this->watched[$number]['modifiers'][$key->value]))
        {
            unset($this->watched[$number]['modifiers'][$key->value]);
            $keyboard->key($key, false, $this->modifiers($event));
        }
        elseif($keyboard && $family && (($flags & $family->value) != 0))
        {
            $this->watched[$number]['modifiers'][$key->value] = $key;
            $keyboard->key($key, true, $this->modifiers($event), false);
        }
    }

    /**
     * AppKit's scrolling is turned as SDL turns it on macOS: x negated, y as it is. A device with
     * precise deltas reports points, any other one lines.
     */
    protected function scroll(NSEvent $event): void
    {
        $pointer = $this->watched[$event->windowNumber()]['pointer'] ?? null;

        if($pointer)
        {
            $this->position($event, $pointer);
            $pointer->scrolled(-$event->scrollingDeltaX(), $event->scrollingDeltaY(), $event->hasPreciseScrollingDeltas());
        }
    }

    /**
     * A move, a drag or a button. A press outside the content, on the title bar or a frame edge, is the
     * window's own and is not the pointer's.
     */
    protected function mouse(NSEvent $event, NSEventType $type): void
    {
        $number = $event->windowNumber();
        $pointer = $this->watched[$number]['pointer'] ?? null;
        $down = in_array($type, [NSEventType::LEFT_MOUSE_DOWN, NSEventType::RIGHT_MOUSE_DOWN, NSEventType::OTHER_MOUSE_DOWN], true);
        $up = in_array($type, [NSEventType::LEFT_MOUSE_UP, NSEventType::RIGHT_MOUSE_UP, NSEventType::OTHER_MOUSE_UP], true);
        $inside = $pointer ? $this->position($event, $pointer, !$down) : false;

        // AppKit names a button only for a press, a release or a drag.
        $button = ($down || $up) ? match($event->buttonNumber()) {
            0 => PointerButton::LEFT,
            1 => PointerButton::RIGHT,
            2 => PointerButton::MIDDLE,
            3 => PointerButton::BACK,
            4 => PointerButton::FORWARD,
            default => null,
        } : null;

        if($button && $down && $inside)
        {
            $this->watched[$number]['buttons'][$button->value] = $button;
            $pointer->button($button, true);
        }
        elseif($button && $up && isset($this->watched[$number]['buttons'][$button->value]))
        {
            unset($this->watched[$number]['buttons'][$button->value]);
            $pointer->button($button, false);
        }
    }

    /**
     * Hands the sink where the event happened, in points from the content's upper-left corner.
     *
     * @param bool $outside whether a position outside the content is handed on too
     * @return bool whether the event happened inside the content
     */
    protected function position(NSEvent $event, PointerSink $pointer, bool $outside = true): bool
    {
        $at = $this->watched[$event->windowNumber()]['window']->contentPoint($event->locationInWindow());

        if($at && ($at[2] || $outside))
        {
            $pointer->moved($at[0], $at[1]);
        }

        return $at[2] ?? false;
    }

    protected function modifiers(NSEvent $event): Modifiers
    {
        $flags = $event->modifierFlags();

        return new Modifiers(
            ($flags & NSEventModifierFlags::SHIFT->value) != 0,
            ($flags & NSEventModifierFlags::CONTROL->value) != 0,
            ($flags & NSEventModifierFlags::OPTION->value) != 0,
            ($flags & NSEventModifierFlags::COMMAND->value) != 0,
        );
    }

    protected function pressed(?GCControllerButtonInput $button): bool
    {
        return $button?->isPressed() ?? false;
    }

    protected function mask(): int
    {
        $mask = 0;
        foreach([
            NSEventMask::KEY_DOWN, NSEventMask::KEY_UP, NSEventMask::FLAGS_CHANGED,
            NSEventMask::LEFT_MOUSE_DOWN, NSEventMask::LEFT_MOUSE_UP, NSEventMask::LEFT_MOUSE_DRAGGED,
            NSEventMask::RIGHT_MOUSE_DOWN, NSEventMask::RIGHT_MOUSE_UP, NSEventMask::RIGHT_MOUSE_DRAGGED,
            NSEventMask::OTHER_MOUSE_DOWN, NSEventMask::OTHER_MOUSE_UP, NSEventMask::OTHER_MOUSE_DRAGGED,
            NSEventMask::MOUSE_MOVED, NSEventMask::SCROLL_WHEEL,
        ] as $one)
        {
            $mask |= $one->value;
        }

        return $mask;
    }
}
