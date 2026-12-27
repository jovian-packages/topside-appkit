<?php

namespace Jovian\UIToolkits\Appkit\Concerns;

use NSEvent;
use NSEventModifierFlags;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;

/**
 * Reads what a key event of AppKit says in topside's terms, for the input driver and for a canvas alike.
 */
trait ReadsKeyEvents
{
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

    /**
     * What a modifier key did: AppKit says only that the modifiers changed. The key is let go when it was
     * held, and went down when its modifier is now on. Caps Lock reports each press as a change of the
     * lock, so it is a press and a release.
     *
     * @return list<bool> each thing the key did, in order: true for down, false for up; none for a key that
     *                    is no modifier, or that was let go without having been seen going down
     */
    protected function modifierSteps(NSEvent $event, ?Key $key, bool $held): array
    {
        $family = match($key) {
            Key::SHIFT_LEFT, Key::SHIFT_RIGHT => NSEventModifierFlags::SHIFT,
            Key::CONTROL_LEFT, Key::CONTROL_RIGHT => NSEventModifierFlags::CONTROL,
            Key::ALT_LEFT, Key::ALT_RIGHT => NSEventModifierFlags::OPTION,
            Key::META_LEFT, Key::META_RIGHT => NSEventModifierFlags::COMMAND,
            default => null,
        };

        return match(true) {
            $key == Key::CAPS_LOCK => [true, false],
            is_null($family) => [],
            $held => [false],
            ($event->modifierFlags() & $family->value) != 0 => [true],
            default => [],
        };
    }
}
