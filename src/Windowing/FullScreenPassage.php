<?php

namespace Jovian\UIToolkits\Appkit\Windowing;

use NSRect;
use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\WindowMode;

/**
 * A window's way into AppKit's full screen and out of it, from AppKit's own notices, whoever asked for it:
 * the window, the menu, or the window's green button. AppKit moves the window over turns of its run loop
 * and drops an ask made meanwhile, so one is kept here until the window is still. It also gives a window
 * that was resized since it opened the size it opened with, so the place the window had is kept too. It
 * is told what AppKit says and touches no window.
 */
final class FullScreenPassage
{
    /** AppKit is moving the window in or out. */
    private bool $moving = false;

    /** From AppKit's notice that the window entered to its notice that it left. */
    private bool $full = false;

    private ?NSRect $frame = null;

    /** @var array{WindowMode, Display|null}|null */
    private ?array $wanted = null;

    public function isMoving(): bool
    {
        return $this->moving;
    }

    public function isFull(): bool
    {
        return $this->full;
    }

    /** AppKit was asked to move the window. */
    public function asked(): void
    {
        $this->moving = true;
    }

    /** AppKit is about to take the window in, from this place. */
    public function entering(?NSRect $frame): void
    {
        [$this->moving, $this->frame] = [true, $frame];
    }

    public function entered(): void
    {
        [$this->moving, $this->full] = [false, true];
    }

    public function leaving(): void
    {
        $this->moving = true;
    }

    public function left(): void
    {
        [$this->moving, $this->full] = [false, false];
    }

    /** AppKit gave up taking the window in: it stands where it stood. */
    public function stayedOut(): void
    {
        [$this->moving, $this->full, $this->frame] = [false, false, null];
    }

    /** AppKit gave up taking the window out. */
    public function stayedIn(): void
    {
        [$this->moving, $this->full] = [false, true];
    }

    /** A mode to take once the window is still. The last one asked for is the one taken. */
    public function want(WindowMode $mode, ?Display $display): void
    {
        $this->wanted = [$mode, $display];
    }

    /**
     * The mode that was kept, handed over once, when the window is still.
     *
     * @return array{WindowMode, Display|null}|null
     */
    public function due(): ?array
    {
        if ($this->moving) {
            return null;
        }
        [$due, $this->wanted] = [$this->wanted, null];

        return $due;
    }

    /** The place to put the window back to, handed over once, when it is out. AppKit can still move it as it says so: this is for the turn after. */
    public function frameToRestore(): ?NSRect
    {
        if ($this->moving || $this->full) {
            return null;
        }
        [$frame, $this->frame] = [$this->frame, null];

        return $frame;
    }
}
