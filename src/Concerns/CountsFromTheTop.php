<?php

namespace Jovian\UIToolkits\Appkit\Concerns;

use NSView;
use NSPoint;

/**
 * Turns AppKit's positions in a window, which count up from its lower-left corner, into topside's, which
 * count down from a view's upper-left one.
 */
trait CountsFromTheTop
{
    /**
     * A point in the base coordinates of a view's window as points from the view's upper-left corner,
     * whether the view is flipped or not.
     *
     * @return array{float, float}
     */
    protected function pointIn(NSView $view, NSPoint $inWindow): array
    {
        $point = $view->convertPointFromView($inWindow, null);
        $bounds = $view->bounds();

        return [
            $point->x - $bounds->x,
            $view->isFlipped() ? $point->y - $bounds->y : ($bounds->y + $bounds->height) - $point->y,
        ];
    }

    /**
     * Points from a view's upper-left corner as a point in the view's own coordinates, flipped or not.
     */
    protected function pointOf(NSView $view, float $x, float $y): NSPoint
    {
        $bounds = $view->bounds();

        return new NSPoint(
            $bounds->x + $x,
            $view->isFlipped() ? $bounds->y + $y : ($bounds->y + $bounds->height) - $y,
        );
    }
}
