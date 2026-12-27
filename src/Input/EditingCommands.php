<?php

namespace Jovian\UIToolkits\Appkit\Input;

use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Contracts\Toolkits\UI\TextCommand;

/**
 * The editing commands macOS makes of keys, by the names of NSStandardKeyBindingResponding, as topside's.
 * Which key gives which command is the system's and the person's own: only names are translated here.
 */
final class EditingCommands
{
    /**
     * @return array{0: TextCommand, 1: ?TextMotion}|null null for a selector topside has no command for
     */
    public static function from(string $selector): ?array
    {
        $extended = str_ends_with($selector, 'AndModifySelection:');
        $motion = self::movement($extended ? substr($selector, 0, -strlen('AndModifySelection:')).':' : $selector);

        return match(true) {
            !is_null($motion) => [$extended ? TextCommand::SELECT : TextCommand::MOVE, $motion],
            !is_null($motion = self::deletion($selector)) => [TextCommand::DELETE, $motion],
            !is_null($motion = self::scrolling($selector)) => [TextCommand::SCROLL, $motion],
            !is_null($command = self::standing($selector)) => [$command, null],
            default => null,
        };
    }

    /**
     * The straight quote a person asked for by a key that keeps the system from curling it; null for any
     * other selector.
     */
    public static function quote(string $selector): ?string
    {
        return match($selector) {
            'insertSingleQuoteIgnoringSubstitution:' => "'",
            'insertDoubleQuoteIgnoringSubstitution:' => '"',
            default => null,
        };
    }

    private static function movement(string $selector): ?TextMotion
    {
        return match($selector) {
            'moveLeft:' => TextMotion::LEFT,
            'moveRight:' => TextMotion::RIGHT,
            'moveWordLeft:' => TextMotion::WORD_LEFT,
            'moveWordRight:' => TextMotion::WORD_RIGHT,
            'moveToLeftEndOfLine:' => TextMotion::LINE_LEFT,
            'moveToRightEndOfLine:' => TextMotion::LINE_RIGHT,
            'moveBackward:' => TextMotion::BACKWARD,
            'moveForward:' => TextMotion::FORWARD,
            'moveWordBackward:' => TextMotion::WORD_BACKWARD,
            'moveWordForward:' => TextMotion::WORD_FORWARD,
            'moveToBeginningOfLine:' => TextMotion::LINE_START,
            'moveToEndOfLine:' => TextMotion::LINE_END,
            'moveUp:' => TextMotion::UP,
            'moveDown:' => TextMotion::DOWN,
            'pageUp:' => TextMotion::PAGE_UP,
            'pageDown:' => TextMotion::PAGE_DOWN,
            'moveToBeginningOfParagraph:' => TextMotion::PARAGRAPH_START,
            'moveToEndOfParagraph:' => TextMotion::PARAGRAPH_END,
            'moveParagraphBackward:' => TextMotion::PARAGRAPH_BACKWARD,
            'moveParagraphForward:' => TextMotion::PARAGRAPH_FORWARD,
            'moveToBeginningOfDocument:' => TextMotion::DOCUMENT_START,
            'moveToEndOfDocument:' => TextMotion::DOCUMENT_END,
            default => null,
        };
    }

    private static function deletion(string $selector): ?TextMotion
    {
        return match($selector) {
            'deleteBackward:', 'deleteBackwardByDecomposingPreviousCharacter:' => TextMotion::BACKWARD,
            'deleteForward:' => TextMotion::FORWARD,
            'deleteWordBackward:' => TextMotion::WORD_BACKWARD,
            'deleteWordForward:' => TextMotion::WORD_FORWARD,
            'deleteToBeginningOfLine:' => TextMotion::LINE_START,
            'deleteToEndOfLine:' => TextMotion::LINE_END,
            'deleteToBeginningOfParagraph:' => TextMotion::PARAGRAPH_START,
            'deleteToEndOfParagraph:' => TextMotion::PARAGRAPH_END,
            default => null,
        };
    }

    private static function scrolling(string $selector): ?TextMotion
    {
        return match($selector) {
            'scrollLineUp:' => TextMotion::UP,
            'scrollLineDown:' => TextMotion::DOWN,
            'scrollPageUp:' => TextMotion::PAGE_UP,
            'scrollPageDown:' => TextMotion::PAGE_DOWN,
            'scrollToBeginningOfDocument:' => TextMotion::DOCUMENT_START,
            'scrollToEndOfDocument:' => TextMotion::DOCUMENT_END,
            default => null,
        };
    }

    private static function standing(string $selector): ?TextCommand
    {
        return match($selector) {
            'insertNewline:', 'insertParagraphSeparator:' => TextCommand::NEW_LINE,
            'insertLineBreak:', 'insertNewlineIgnoringFieldEditor:' => TextCommand::LINE_BREAK,
            'insertTab:', 'insertTabIgnoringFieldEditor:' => TextCommand::TAB,
            'insertBacktab:' => TextCommand::BACK_TAB,
            'cancelOperation:' => TextCommand::CANCEL,
            'selectAll:' => TextCommand::SELECT_ALL,
            'cut:' => TextCommand::CUT,
            'copy:' => TextCommand::COPY,
            'paste:' => TextCommand::PASTE,
            'undo:' => TextCommand::UNDO,
            'redo:' => TextCommand::REDO,
            'transpose:' => TextCommand::TRANSPOSE,
            default => null,
        };
    }
}
