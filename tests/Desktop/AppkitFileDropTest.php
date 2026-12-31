<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\Views\FileDragLeft;
use Surface\Contracts\Toolkits\Mail\Views\FilesDropped;
use Surface\Contracts\Toolkits\Mail\Views\FileDragMoved;
use Surface\Contracts\Toolkits\Mail\Views\FileDragEntered;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file: this test opens it and asserts everything on it. Only a person's mouse
 * starts a drag, so the window's FileDrops is handed what AppKit's description of one is read for: a
 * pasteboard of the test's own, a point and the operations the source allows.
 */

/**
 * A point of a view, from its upper-left corner, in the base coordinates of its window.
 */
function dropSpot(NSView $view, float $x, float $y): NSPoint
{
    $rect = $view->convertRectToView($view->bounds(), null);

    return new NSPoint($rect->x + $x, $rect->y + $rect->height - $y);
}

/**
 * The same point, from the upper-left corner of another view around it.
 *
 * @return array{float, float}
 */
function dropSpotIn(NSView $around, NSPoint $spot): array
{
    $rect = $around->convertRectToView($around->bounds(), null);

    return [$spot->x - $rect->x, $rect->y + $rect->height - $spot->y];
}

/**
 * The types a view, or one inside it, takes drops of by itself.
 *
 * @return list<string>
 */
function ownDropTypes(NSView $view): array
{
    return array_merge($view->registeredDraggedTypes(), ...array_map(ownDropTypes(...), $view->subviews()));
}

it('hands files dropped on a window to the innermost primitive that accepts them', function () {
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

    $folder = sys_get_temp_dir().'/file-drop-'.uniqid();
    mkdir("{$folder}/second", 0777, true);
    mkdir("{$folder}/a first");
    touch("{$folder}/notes.txt");
    $paths = ["{$folder}/second", "{$folder}/a first", "{$folder}/notes.txt"];

    $files = NSPasteboard::pasteboardWithUniqueName();
    $files->clearContents();
    $files->writeObjects([
        NSURL::fileURLWithPath($paths[0]),
        NSURL::URLWithString('https://example.org/not-a-file'),
        NSURL::fileURLWithPath($paths[1]),
        NSURL::fileURLWithPath($paths[2]),
    ]);
    $words = NSPasteboard::pasteboardWithUniqueName();
    $words->clearContents();
    $words->setStringForType('no file', NSPasteboardTypeString);

    $windowBridge = new AppkitWindowBridge($app);
    $windowBridge->bringOnline();
    $toolkitBridge = new AppkitToolkitBridge($app);

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit file drop', width: 480, height: 420)))->toBeTrue();
        $native = $window->nativeWindow();
        $delegate = $native->delegate();

        // One delegate answers for the window and for a drag over it.
        expect($delegate->respondsToSelector('windowShouldClose:'))->toBeTrue()
            ->and($delegate->respondsToSelector('draggingEntered:'))->toBeTrue()
            ->and($delegate->respondsToSelector('performDragOperation:'))->toBeTrue();

        $root = $toolkitBridge->kit($window)->column('root');
        $outer = $root->column('outer', 6, 20);
        $outer->setStyle(Style::empty()->withFill(Fill::BOTH));
        $note = $outer->label('note', 'Drop here');
        $inner = $outer->column('inner');
        $inner->setStyle(Style::empty()->withMinSize(new Size(200, 60)));
        $inner->label('deep', 'Or here');
        $text = $outer->textArea('text', 'Text');
        $text->setStyle(Style::empty()->withMinSize(new Size(200, 40)));
        $line = $outer->textInput('line', 'A line');
        $image = $outer->image('image');
        $web = $outer->webView('web');
        $web->setStyle(Style::empty()->withMinSize(new Size(200, 40)));
        $video = $outer->video('video');

        for ($tries = 0; $tries < 150 && !$native->isKeyWindow(); $tries++) {
            $windowBridge->commit(0.02);
        }
        $windowBridge->commit(0.02);

        $application = NSApplication::sharedApplication();
        $woken = static function () use ($application): bool {
            $any = false;
            while ($application->nextEventMatchingMaskUntilDateInModeDequeue(NSEventMask::APPLICATION_DEFINED, NSDate::distantPast(), NSDefaultRunLoopMode, true)) {
                $any = true;
            }

            return $any;
        };
        $drain = static fn (): array => array_values(array_filter(
            $toolkitBridge->mailbox()->drain(),
            static fn (object $mail): bool => $mail instanceof PrimitiveMail,
        ));
        $drops = $window->fileDrops();
        $any = NSDragOperation::EVERY->value;
        $onNote = dropSpot($note->native(), 3.0, 4.0);
        $onInner = dropSpot($inner->native(), 150.0, 50.0);
        $drain();
        $woken();

        // Nothing accepts until asked.
        expect($drops->entered($files, $onNote, $any))->toBe(NSDragOperation::NONE)
            ->and($drops->dropped($files, $onNote, $any))->toBeFalse()
            ->and($drain())->toBe([])
            ->and($woken())->toBeFalse();

        $outer->acceptFiles();
        $inner->acceptFiles();
        $ofOuter = ['main', 'root.outer', $outer->uuid()];
        $ofInner = ['main', 'root.outer.inner', $inner->uuid()];

        // Over a label that accepts none, the drag is for the column around it, in the column's own points.
        expect($drops->entered($files, $onNote, $any))->toBe(NSDragOperation::COPY)
            ->and($drops->count())->toBe(3)
            ->and($woken())->toBeTrue()
            ->and($drain())->toEqual([new FileDragEntered(...[...$ofOuter, ...dropSpotIn($outer->native(), $onNote), 3])]);

        // AppKit asks again while the drag rests, and nothing more is posted.
        expect($drops->moved($onNote, $any))->toBe(NSDragOperation::COPY)
            ->and($drain())->toBe([])
            ->and($woken())->toBeFalse();

        // Into the primitive inside it, over that, and out of the window.
        $farther = dropSpot($inner->native(), 160.0, 40.0);
        $drops->moved($onInner, $any);
        $drops->moved($farther, $any);
        $drops->left();
        $drops->left();

        expect($drain())->toEqual([
            new FileDragLeft(...$ofOuter),
            new FileDragEntered(...[...$ofInner, ...dropSpotIn($inner->native(), $onInner), 3]),
            new FileDragMoved(...[...$ofInner, ...dropSpotIn($inner->native(), $farther), 3]),
            new FileDragLeft(...$ofInner),
        ]);

        // What a drop does is one of what the source allows, and never takes the files from it.
        $drops->entered($files, $onNote, $any);
        expect($drops->moved($onNote, NSDragOperation::LINK->value | NSDragOperation::GENERIC->value))->toBe(NSDragOperation::LINK)
            ->and($drops->moved($onNote, NSDragOperation::GENERIC->value))->toBe(NSDragOperation::GENERIC);
        $drain();
        expect($drops->moved($onNote, NSDragOperation::MOVE->value | NSDragOperation::DELETE->value))->toBe(NSDragOperation::NONE)
            ->and($drain())->toEqual([new FileDragLeft(...$ofOuter)]);

        // Dropped, in the order of the pasteboard and without what is not a file.
        $drops->entered($files, $onInner, $any);
        $drain();
        expect($drops->dropped($files, $onInner, $any))->toBeTrue()
            ->and($drain())->toEqual([new FilesDropped(...[...$ofInner, $paths, ...dropSpotIn($inner->native(), $onInner)])]);
        $drops->left();
        expect($drain())->toBe([]);

        // A drag with no file in it is for nobody, and so is one off the content.
        expect($drops->entered($words, $onNote, $any))->toBe(NSDragOperation::NONE)
            ->and($drops->dropped($words, $onNote, $any))->toBeFalse()
            ->and($drops->entered($files, new NSPoint(-50.0, -50.0), $any))->toBe(NSDragOperation::NONE)
            ->and($drain())->toBe([]);

        // Disabled under the drag, the inner one is passed over for the one around it, which was not told
        // that the drag left what the program disabled.
        $drops->entered($files, $onInner, $any);
        $drain();
        $inner->setEnabled(false);
        expect($drops->moved($onInner, $any))->toBe(NSDragOperation::COPY)
            ->and($drain())->toEqual([new FileDragEntered(...[...$ofOuter, ...dropSpotIn($outer->native(), $onInner), 3])]);
        $inner->setEnabled(true);
        $drops->left();
        $drain();

        // A view that takes drops by itself goes on doing so inside a column that accepts files, until its
        // own primitive does. An image never keeps a drag from what is around it.
        // AppKit registers a text view a while after it is in a window.
        for ($tries = 0; $tries < 100 && ownDropTypes($text->native()) === []; $tries++) {
            $windowBridge->commit(0.02);
        }
        $drain();
        $own = ownDropTypes($text->native());
        $ownWeb = ownDropTypes($web->native());
        expect($own)->not->toBe([])
            ->and($ownWeb)->not->toBe([])
            ->and(ownDropTypes($image->native()))->toBe([]);

        $text->acceptFiles();
        $web->acceptFiles();
        $video->acceptFiles();
        expect(ownDropTypes($text->native()))->toBe([])
            ->and(ownDropTypes($web->native()))->toBe([])
            ->and(ownDropTypes($video->native()))->toBe([]);

        $turns = static function () use ($windowBridge): void {
            for ($turn = 0; $turn < 10; $turn++) {
                $windowBridge->commit(0.02);
            }
        };

        // Read-only and back, AppKit registers the text view again, and it is let go of again.
        $text->setReadOnly(true);
        $turns();
        $text->setReadOnly(false);
        $turns();
        $drain();
        expect(ownDropTypes($text->native()))->toBe([]);

        $onText = dropSpot($text->native(), 5.0, 5.0);
        expect($drops->entered($files, $onText, $any))->toBe(NSDragOperation::COPY)
            ->and($drain()[0]->path())->toBe('root.outer.text');
        $drops->left();

        $text->acceptFiles(false);
        $web->acceptFiles(false);
        expect(ownDropTypes($text->native()))->toEqualCanonicalizing($own)
            ->and(ownDropTypes($web->native()))->toEqualCanonicalizing($ownWeb);

        // The editor AppKit lays over a text field while it is typed in takes drops by itself too. It lets go
        // of them, by the next turn, while the field it is over accepts files.
        $native->makeFirstResponder($line->native());
        $windowBridge->commit(0.0);
        $editor = $native->firstResponder();
        $ownEditor = ownDropTypes($editor);
        expect($editor)->toBeInstanceOf(NSTextView::class)
            ->and($ownEditor)->not->toBe([]);

        $line->acceptFiles();
        $windowBridge->commit(0.0);
        $drain();
        expect(ownDropTypes($editor))->toBe([])
            ->and($drops->entered($files, dropSpot($line->native(), 6.0, 8.0), $any))->toBe(NSDragOperation::COPY)
            ->and($drain()[0]->path())->toBe('root.outer.line');
        $drops->left();

        $native->makeFirstResponder(null);
        $windowBridge->commit(0.0);
        expect(ownDropTypes($editor))->toEqualCanonicalizing($ownEditor);

        $native->makeFirstResponder($line->native());
        $windowBridge->commit(0.0);
        expect(ownDropTypes($native->firstResponder()))->toBe([]);
        $line->acceptFiles(false);
        expect(ownDropTypes($editor))->toEqualCanonicalizing($ownEditor);

        // The column that fills the window takes what nothing in it does.
        $outer->acceptFiles(false);
        $root->acceptFiles();
        $drain();
        expect($drops->entered($files, $onNote, $any))->toBe(NSDragOperation::COPY)
            ->and($drain()[0]->path())->toBe('root');

        // Removed under the drag, everything is let go of and nothing is posted.
        $root->acceptFiles(false);
        $drops->entered($files, $onInner, $any);
        $drain();
        $outer->remove();
        expect($drops->moved($onInner, $any))->toBe(NSDragOperation::NONE)
            ->and($drops->dropped($files, $onInner, $any))->toBeFalse();
        $drops->left();
        expect($drain())->toBe([])
            ->and((fn (): array => $this->accepting)->call($drops))->toBe([])
            ->and($log->records)->toBe([]);

        $window->close();
        expect($window->fileDrops())->toBeNull();
    } finally {
        $files->releaseGlobally();
        $words->releaseGlobally();
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
        array_map('rmdir', array_slice($paths, 0, 2));
        unlink($paths[2]);
        rmdir($folder);
    }
});
