<?php

use Jovian\UIToolkits\Appkit\Input\EditingCommands;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;

/*
 * Names alone are translated, so nothing here needs a window or AppKit.
 */

it('turns each movement into a move, and into a selection when it modifies one', function (string $name, TextMotion $motion) {
    expect(EditingCommands::from("{$name}:"))->toBe([TextCommand::MOVE, $motion])
        ->and(EditingCommands::from("{$name}AndModifySelection:"))->toBe([TextCommand::SELECT, $motion]);
})->with([
    ['moveLeft', TextMotion::LEFT],
    ['moveRight', TextMotion::RIGHT],
    ['moveWordLeft', TextMotion::WORD_LEFT],
    ['moveWordRight', TextMotion::WORD_RIGHT],
    ['moveToLeftEndOfLine', TextMotion::LINE_LEFT],
    ['moveToRightEndOfLine', TextMotion::LINE_RIGHT],
    ['moveBackward', TextMotion::BACKWARD],
    ['moveForward', TextMotion::FORWARD],
    ['moveWordBackward', TextMotion::WORD_BACKWARD],
    ['moveWordForward', TextMotion::WORD_FORWARD],
    ['moveToBeginningOfLine', TextMotion::LINE_START],
    ['moveToEndOfLine', TextMotion::LINE_END],
    ['moveUp', TextMotion::UP],
    ['moveDown', TextMotion::DOWN],
    ['pageUp', TextMotion::PAGE_UP],
    ['pageDown', TextMotion::PAGE_DOWN],
    ['moveToBeginningOfParagraph', TextMotion::PARAGRAPH_START],
    ['moveToEndOfParagraph', TextMotion::PARAGRAPH_END],
    ['moveParagraphBackward', TextMotion::PARAGRAPH_BACKWARD],
    ['moveParagraphForward', TextMotion::PARAGRAPH_FORWARD],
    ['moveToBeginningOfDocument', TextMotion::DOCUMENT_START],
    ['moveToEndOfDocument', TextMotion::DOCUMENT_END],
]);

it('turns each other command it knows into its own', function (string $selector, TextCommand $command, ?TextMotion $motion = null) {
    expect(EditingCommands::from($selector))->toBe([$command, $motion]);
})->with([
    ['deleteBackward:', TextCommand::DELETE, TextMotion::BACKWARD],
    ['deleteBackwardByDecomposingPreviousCharacter:', TextCommand::DELETE, TextMotion::BACKWARD],
    ['deleteForward:', TextCommand::DELETE, TextMotion::FORWARD],
    ['deleteWordBackward:', TextCommand::DELETE, TextMotion::WORD_BACKWARD],
    ['deleteWordForward:', TextCommand::DELETE, TextMotion::WORD_FORWARD],
    ['deleteToBeginningOfLine:', TextCommand::DELETE, TextMotion::LINE_START],
    ['deleteToEndOfLine:', TextCommand::DELETE, TextMotion::LINE_END],
    ['deleteToBeginningOfParagraph:', TextCommand::DELETE, TextMotion::PARAGRAPH_START],
    ['deleteToEndOfParagraph:', TextCommand::DELETE, TextMotion::PARAGRAPH_END],
    ['scrollLineUp:', TextCommand::SCROLL, TextMotion::UP],
    ['scrollLineDown:', TextCommand::SCROLL, TextMotion::DOWN],
    ['scrollPageUp:', TextCommand::SCROLL, TextMotion::PAGE_UP],
    ['scrollPageDown:', TextCommand::SCROLL, TextMotion::PAGE_DOWN],
    ['scrollToBeginningOfDocument:', TextCommand::SCROLL, TextMotion::DOCUMENT_START],
    ['scrollToEndOfDocument:', TextCommand::SCROLL, TextMotion::DOCUMENT_END],
    ['insertNewline:', TextCommand::NEW_LINE],
    ['insertParagraphSeparator:', TextCommand::NEW_LINE],
    ['insertLineBreak:', TextCommand::LINE_BREAK],
    ['insertNewlineIgnoringFieldEditor:', TextCommand::LINE_BREAK],
    ['insertTab:', TextCommand::TAB],
    ['insertTabIgnoringFieldEditor:', TextCommand::TAB],
    ['insertBacktab:', TextCommand::BACK_TAB],
    ['cancelOperation:', TextCommand::CANCEL],
    ['selectAll:', TextCommand::SELECT_ALL],
    ['cut:', TextCommand::CUT],
    ['copy:', TextCommand::COPY],
    ['paste:', TextCommand::PASTE],
    ['undo:', TextCommand::UNDO],
    ['redo:', TextCommand::REDO],
    ['transpose:', TextCommand::TRANSPOSE],
]);

it('knows the two straight quotes, and no command for any other name', function () {
    expect(EditingCommands::quote('insertSingleQuoteIgnoringSubstitution:'))->toBe("'")
        ->and(EditingCommands::quote('insertDoubleQuoteIgnoringSubstitution:'))->toBe('"')
        ->and(EditingCommands::quote('insertNewline:'))->toBeNull()
        ->and(EditingCommands::from('noop:'))->toBeNull()
        ->and(EditingCommands::from('yank:'))->toBeNull()
        ->and(EditingCommands::from('deleteToMarkAndModifySelection:'))->toBeNull()
        ->and(EditingCommands::from(''))->toBeNull();
});
