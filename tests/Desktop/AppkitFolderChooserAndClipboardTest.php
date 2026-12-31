<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\SaveAnswered;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Windowing\WindowOptions;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitAPI;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * ONE real window in the whole file. The clipboard is a pasteboard with a name of its own: the person's is
 * neither read nor written. The panel is drawn by another process, so the test ends its sheet from here.
 */

it('asks an open panel for files, folders or either, and keeps text on a pasteboard', function () {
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

    $folder = realpath(sys_get_temp_dir()).'/open-panel-'.uniqid();
    mkdir($folder);
    $pasteboard = NSPasteboard::pasteboardWithUniqueName();

    $windowBridge = new AppkitWindowBridge($app);
    $windowBridge->bringOnline();
    $toolkitBridge = new class($app, $pasteboard) extends AppkitToolkitBridge {
        public function __construct(RenderedInstance $app, private NSPasteboard $pasteboard)
        {
            parent::__construct($app);
        }

        protected function wireAPILibrary(): void
        {
            $this->api = new AppkitToolkitAPI($this->pasteboard);
        }
    };

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'AppKit folder chooser', width: 480, height: 320)))->toBeTrue();
        $native = $window->nativeWindow();
        $kit = $toolkitBridge->kit($window);
        $kit->column('root', 0, 20)->label('line', 'A folder chooser, and a clipboard of its own');

        $until = static function (Closure $done) use ($windowBridge): void {
            for ($tries = 0; $tries < 250 && !$done(); $tries++) {
                $windowBridge->commit(0.02);
            }
        };
        $until($native->isKeyWindow(...));

        // What the panel is told, then its sheet ended with a button's answer.
        $ask = function (OpenRequest $request, int $button) use ($kit, $native, $until): array {
            $answer = null;
            $kit->openFile($request, function (OpenAnswered $given) use (&$answer): void {
                $answer = $given;
            });
            $until(static fn (): bool => $native->attachedSheet() instanceof NSOpenPanel);
            $panel = $native->attachedSheet();
            expect($panel)->toBeInstanceOf(NSOpenPanel::class);
            $told = [
                $panel->canChooseFiles(),
                $panel->canChooseDirectories(),
                $panel->allowsMultipleSelection(),
                count($panel->allowedContentTypes()),
            ];

            $until($panel->isKeyWindow(...));
            expect($panel->isKeyWindow())->toBeTrue('the panel did not become key');

            $native->endSheetReturnCode($panel, $button);
            $until(static function () use (&$answer, $native): bool {
                return !is_null($answer) && is_null($native->attachedSheet());
            });
            $until($native->isKeyWindow(...));
            expect($native->isKeyWindow())->toBeTrue('the window did not get the keyboard back from the panel');

            return [$told, $answer];
        };

        [$told, $answer] = $ask(new OpenRequest('A file', $folder, ['json']), NSModalResponseCancel);
        expect($told)->toBe([true, false, false, 1])
            ->and($answer)->toEqual(new OpenAnswered('main', null));

        // With nothing selected, a panel that takes folders answers with the one it shows.
        [$told, $answer] = $ask(new OpenRequest('Folders', $folder, ['json'], OpenKind::FOLDERS, true), NSModalResponseOK);
        expect($told)->toBe([false, true, true, 0])
            ->and(array_map(realpath(...), $answer->paths))->toBe([$folder])
            ->and($answer->path)->toBe($answer->paths[0]);

        [$told, $answer] = $ask(new OpenRequest('Either', $folder, ['json'], OpenKind::EITHER), NSModalResponseCancel);
        expect($told)->toBe([true, true, false, 1])
            ->and($answer->paths)->toBe([]);

        // A save panel gives the keyboard back the same way.
        $saved = null;
        $kit->saveFile(new SaveRequest('list.json', 'Save', $folder), function (SaveAnswered $given) use (&$saved): void {
            $saved = $given;
        });
        $until(static fn (): bool => $native->attachedSheet() instanceof NSSavePanel);
        $panel = $native->attachedSheet();
        expect($panel)->toBeInstanceOf(NSSavePanel::class);
        $until($panel->isKeyWindow(...));
        $native->endSheetReturnCode($panel, NSModalResponseCancel);
        $until(static function () use (&$saved, $native): bool {
            return !is_null($saved) && is_null($native->attachedSheet()) && $native->isKeyWindow();
        });
        expect($saved)->toEqual(new SaveAnswered('main', null))
            ->and($native->isKeyWindow())->toBeTrue('the window did not get the keyboard back from the save panel');

        // The clipboard: nothing on it, then text as it was written, then text that is empty.
        $clipboard = $kit->clipboard();
        $text = "caf\u{E9}\r\n\t\u{1F469}\u{200D}\u{1F467} two";
        expect($clipboard->readText())->toBeNull()
            ->and($clipboard->writeText($text))->toBeTrue()
            ->and($clipboard->readText())->toBe($text)
            ->and($pasteboard->stringForType(NSPasteboardTypeString))->toBe($text)
            ->and($clipboard->writeText(''))->toBeTrue()
            ->and($clipboard->readText())->toBe('');

        // What another program put there in its place, with no text in it.
        $pasteboard->clearContents();
        $pasteboard->writeObjects([NSURL::fileURLWithPath($folder)]);
        expect($clipboard->readText())->toBeNull()
            ->and($log->records)->toBe([]);

        // Text the pasteboard cannot hold leaves what is on it alone.
        $clipboard->writeText('kept');
        expect($clipboard->writeText("bad \xC3\x28"))->toBeFalse()
            ->and($clipboard->readText())->toBe('kept')
            ->and($log->records)->toHaveCount(1);
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
        $pasteboard->releaseGlobally();
        rmdir($folder);
    }
});
