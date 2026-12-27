<?php

namespace Jovian\UIToolkits\Appkit\Concerns;

use NSEvent;
use NSEventType;
use Surface\Contracts\Input\PointerButton;

/**
 * Reads what a mouse or scroll event of AppKit says in topside's terms, for the input driver and for a
 * canvas alike. The modifiers held are read as a key event's are, by ReadsKeyEvents.
 */
trait ReadsPointerEvents
{
    /**
     * The button of a press or a release. The event's type names the left and the right one, and its
     * button number, which AppKit leaves at 0 in a right-button event it is asked to make, the others.
     * Null for a button topside has no name for.
     */
    protected function pointerButton(NSEvent $event): ?PointerButton
    {
        return match($event->type()) {
            NSEventType::LEFT_MOUSE_DOWN, NSEventType::LEFT_MOUSE_UP => PointerButton::LEFT,
            NSEventType::RIGHT_MOUSE_DOWN, NSEventType::RIGHT_MOUSE_UP => PointerButton::RIGHT,
            default => match($event->buttonNumber()) {
                2 => PointerButton::MIDDLE,
                3 => PointerButton::BACK,
                4 => PointerButton::FORWARD,
                default => null,
            },
        };
    }

    /**
     * AppKit's scrolling is turned as SDL turns it on macOS: x negated, y as it is. A device with
     * precise deltas reports points, any other one lines.
     *
     * @return array{float, float, bool} the distance across and down, and whether it is in points
     */
    protected function scrollDistance(NSEvent $event): array
    {
        // Taken from zero, so that no distance across reads 0 and not -0.
        return [0.0 - $event->scrollingDeltaX(), $event->scrollingDeltaY(), $event->hasPreciseScrollingDeltas()];
    }
}
