<?php

namespace Jovian\UIToolkits\Appkit\Menus;

use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Contracts\Toolkits\Menus\StandardKind;

/**
 * What a standard item of an Edit menu does on macOS: it sends its action to whatever has the keyboard, so a
 * text field undoes, cuts, copies, pastes and selects by itself.
 */
final readonly class EditingAction
{
    private function __construct(
        public string $selector,
        public Shortcut $shortcut,
    ) {}

    /**
     * The action of an item, or null when it posts its mail instead: it is not of an Edit menu, or the
     * application gave it an id of its own to hear it by.
     */
    public static function of(StandardItem $item): ?self
    {
        [$selector, $keys] = match ($item->standard) {
            StandardKind::UNDO => ['undo:', 'Primary+Z'],
            StandardKind::REDO => ['redo:', 'Primary+Shift+Z'],
            StandardKind::CUT => ['cut:', 'Primary+X'],
            StandardKind::COPY => ['copy:', 'Primary+C'],
            StandardKind::PASTE => ['paste:', 'Primary+V'],
            StandardKind::PASTE_AND_MATCH_STYLE => ['pasteAsPlainText:', 'Primary+Alt+Shift+V'],
            StandardKind::SELECT_ALL => ['selectAll:', 'Primary+A'],
            default => [null, null],
        };

        return is_null($selector) || $item->id !== StandardItem::make($item->standard)->id
            ? null
            : new self($selector, $item->shortcut ?? Shortcut::of($keys));
    }
}
