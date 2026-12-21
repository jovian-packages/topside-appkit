<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\NutsAndBolts\Color;
use Surface\Contracts\Toolkits\UI\CollectionItem;
use Surface\Contracts\Toolkits\UI\Corners;
use Surface\Contracts\Toolkits\UI\ListRow;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TableColumn;
use Surface\Contracts\Toolkits\UI\TreeNode;
use Surface\Contracts\Toolkits\Mail\Views\AudioEnded;
use Surface\Contracts\Toolkits\Mail\Views\AudioFailed;
use Surface\Contracts\Toolkits\Mail\Views\AudioPlaying;
use Surface\Contracts\Toolkits\Mail\Views\ButtonClicked;
use Surface\Contracts\Toolkits\Mail\Views\VideoEnded;
use Surface\Contracts\Toolkits\Mail\Views\VideoFailed;
use Surface\Contracts\Toolkits\Mail\Views\VideoPaused;
use Surface\Contracts\Toolkits\Mail\Views\VideoPlaying;
use Surface\Contracts\Toolkits\Mail\Views\RowSelected;
use Surface\Contracts\Toolkits\Mail\Views\WebViewLoaded;
use Surface\Contracts\Toolkits\Mail\Views\SplitMoved;
use Surface\Contracts\Toolkits\Mail\Views\NodeSelected;
use Surface\Contracts\Toolkits\Mail\Views\PrimitiveClicked;
use Surface\Contracts\Toolkits\Mail\Views\ItemActivated;
use Surface\Contracts\Toolkits\Mail\Views\DateChanged;
use Surface\Contracts\Toolkits\Mail\Views\TabSelected;
use Surface\Contracts\Toolkits\Mail\Views\TextChanged;
use Surface\Contracts\Toolkits\Mail\Views\Toggled;
use Surface\Contracts\Toolkits\Mail\Windows\WindowCloseRequested;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocused;
use Surface\Contracts\Toolkits\Mail\Windows\WindowResized;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitBridge;
use Jovian\UIToolkits\Appkit\UI\AppkitCollectionView;
use Jovian\UIToolkits\Appkit\UI\AppkitListView;
use Jovian\UIToolkits\Appkit\UI\AppkitTable;
use Jovian\UIToolkits\Appkit\UI\AppkitTree;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowBridge;

/*
 * Gate G3 & G4: ONE real window in the whole file.
 */

it('builds every registered AppKit primitive, reads values back natively, raises mail, and reports window notices (G3 + G4)', function () {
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

    $windowBridge = new AppkitWindowBridge($app);
    $windowBridge->bringOnline();
    $toolkitBridge = new AppkitToolkitBridge($app);

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'G3/G4 AppKit', width: 520, height: 420)))->toBeTrue();

        $kit = $toolkitBridge->kit($window)->confirmClose();
        $root = $kit->column('root', spacing: 6, padding: 8);
        $top = $root->row('top', 8);
        $clicky = $top->column('clicky');
        $clicky->label('inside', 'Click me');
        $clicky->setClickable(true);

        // Style readback from CALayer
        $label = $root->label('lbl', 'Hello');
        $label->setStyle(
            Style::empty()
                ->withBackground(Color::hex('#223344'))
                ->withCornerRadius(Corners::parse(8))
                ->withClip(true),
        );
        expect($label->native()->stringValue())->toBe('Hello')
            ->and($label->native()->layer()->cornerRadius())->toBe(8.0)
            ->and($label->native()->layer()->masksToBounds())->toBeTrue();

        // Button + click mail
        $btn = $root->button('btn', 'Tap');
        expect($btn->native()->title())->toBe('Tap');
        $btn->native()->performClick(null);

        // TextInput + TextArea + change notifications
        $input = $root->textInput('inp', 'abc', 'hint');
        expect($input->native()->stringValue())->toBe('abc');
        $input->native()->setStringValue('typed');
        NSNotificationCenter::defaultCenter()->postNotificationNameObject(NSControlTextDidChangeNotification, $input->native());

        $area = $root->textArea('area', 'body');
        expect($area->native()->string())->toBe('body');
        $area->native()->setString('typed body');
        NSNotificationCenter::defaultCenter()->postNotificationNameObject(NSTextDidChangeNotification, $area->native());

        // Basic controls readback
        $cb = $root->checkbox('cb', 'Accept', true);
        expect($cb->native()->state())->toBe(NSControlStateValue::ON);

        $toggle = $root->toggle('tog', true);
        expect($toggle->native()->state())->toBe(NSControlStateValue::ON);

        $tbtn = $root->toggleButton('tbtn', 'Pin', true);
        expect($tbtn->native()->state())->toBe(NSControlStateValue::ON);

        $seg = $root->segmentedControl('seg', ['A', 'B', 'C'], 1);
        expect($seg->native()->selectedSegment())->toBe(1);

        $dd = $root->dropdown('dd', ['One', 'Two'], 1);
        expect($dd->native()->indexOfSelectedItem())->toBe(1);

        $combo = $root->comboBox('combo', 'val', ['val', 'other']);
        expect($combo->native()->stringValue())->toBe('val');

        $dp = $root->datepicker('dp', new DateTimeImmutable('2026-12-11'));
        expect($dp->native())->toBeInstanceOf(NSDatePicker::class);

        $slider = $root->slider('sl', 0.0, 100.0, 42.0);
        expect($slider->native()->doubleValue())->toBe(42.0);

        $prog = $root->progressBar('pb', 0.5);
        expect($prog->native()->doubleValue())->toBe(0.5);

        $spin = $root->spinner('sp', true);
        expect($spin->native())->toBeInstanceOf(NSProgressIndicator::class);

        $sep = $root->separator('sep', true);
        expect($sep->native())->toBeInstanceOf(NSBox::class);

        $spacer = $root->spacer('gap');
        expect($spacer->native())->toBeInstanceOf(NSView::class);

        $link = $root->link('lnk', 'NASA', 'https://nasa.gov');
        expect($link->native()->title())->toBe('NASA');

        $img = $root->image('img', null);
        expect($img->native())->toBeInstanceOf(NSImageView::class);

        // Real Table (NSTableView) + native row count + selection mail
        /** @var AppkitTable $table */
        $table = $root->table('tbl', [new TableColumn('name', 'Name')], [['name' => 'Alpha'], ['name' => 'Beta']]);
        expect($table->tableView())->toBeInstanceOf(NSTableView::class)
            ->and($table->tableView()->numberOfRows())->toBe(2);
        $table->setSelectedRow(1);
        expect($table->tableView()->selectedRow())->toBe(1);
        // A person picks the other row: raised through AppKit's own selection call.
        $table->tableView()->selectRowIndexesByExtendingSelection(NSIndexSet::indexSetWithIndex(0), false);

        // Real Tree (NSOutlineView)
        /** @var AppkitTree $tree */
        $tree = $root->tree('tree', [new TreeNode('root1', 'Root', [new TreeNode('child1', 'Child')], expanded: true)]);
        expect($tree->outlineView())->toBeInstanceOf(NSOutlineView::class)
            ->and($tree->outlineView()->numberOfRows())->toBe(2);

        // Real ListView (one-column NSTableView, no header)
        /** @var AppkitListView $list */
        $list = $root->listView('list', [new ListRow('r1', 'First'), new ListRow('r2', 'Second')]);
        expect($list->tableView())->toBeInstanceOf(NSTableView::class)
            ->and($list->tableView()->headerView())->toBeNull()
            ->and($list->tableView()->numberOfRows())->toBe(2);

        // Real CollectionView (NSCollectionView + setSelectionIndexPaths)
        /** @var AppkitCollectionView $cv */
        $cv = $top->collectionView('cv', [new CollectionItem('c1', 'Tile 1'), new CollectionItem('c2', 'Tile 2')]);
        expect($cv->collectionView())->toBeInstanceOf(NSCollectionView::class)
            ->and($cv->collectionView()->numberOfItemsInSection(0))->toBe(2);
        $cv->setSelected('c2');
        expect(count($cv->collectionView()->selectionIndexPaths()))->toBe(1)
            ->and($cv->collectionView()->selectionIndexPaths()[0]->item())->toBe(1);

        // Real WebView (WKWebView)
        $wv = $root->webView('wv', null);
        expect($wv->native())->toBeInstanceOf(WKWebView::class);

        // Containers: Row, Overlay, ScrollView, SplitView, TabView, Grid, Flow, Fixed
        $row = $root->row('r', 4);
        $overlay = $root->overlay('ov');
        $scroll = $root->scrollView('sv');
        $split = $root->splitView('split', true, 0.5);
        $split->label('left', 'Left');
        $split->label('right', 'Right');
        $tabs = $root->tabView('tabs', ['First', 'Second'], 0);
        $tabs->label('t1', 'Tab 1');
        $tabs->label('t2', 'Tab 2');
        $tabs->setSelected(1);
        $tabs->native()->selectTabViewItemWithIdentifier('t1');
        $grid = $root->grid('grid', 2, 4);
        $flow = $root->flow('flow', 4);
        $fixed = $root->fixed('fixed');

        // Three children in a two-column grid make two rows of two cells.
        $grid->label('g1', 'One');
        $grid->label('g2', 'Two');
        $grid->label('g3', 'Three');
        expect($grid->native()->numberOfColumns())->toBe(2)
            ->and($grid->native()->numberOfRows())->toBe(2)
            ->and($grid->native()->rowSpacing())->toBe(4.0)
            ->and($flow->lines())->toBe([]);

        // A flow as wide as the window, given more labels than fit on one line, wraps them.
        $flow->setStyle(Style::empty()->withFill(Fill::HORIZONTAL));
        foreach (range(1, 12) as $i) {
            $flow->label("k{$i}", "Keyword {$i}");
        }
        for ($turn = 0; $turn < 5; $turn++) {
            $windowBridge->commit(0.02);
        }
        $width = $flow->native()->bounds()->width;
        $lines = $flow->lines();
        expect($width)->toBeGreaterThan(0.0)
            ->and(count($lines))->toBeGreaterThan(1)
            ->and(array_sum(array_map('count', $lines)))->toBe(12);
        foreach ($lines as $line) {
            $last = end($line)->frame();
            expect($last->x + $last->width)->toBeLessThanOrEqual($width + 0.5);
        }

        // What a person does to a checkbox, a toggle button and a clickable row.
        $cb->native()->performClick(null);
        $tbtn->native()->performClick(null);
        expect($cb->native()->state())->toBe(NSControlStateValue::OFF)
            ->and($cb->isChecked())->toBeFalse()
            ->and($tbtn->isPressed())->toBeFalse();
        $row->setClickable(true);
        expect($row->native()->gestureRecognizers())->toHaveCount(1);
        $row->setClickable(false);
        expect($row->native()->gestureRecognizers())->toHaveCount(0);
        expect($row->native())->toBeInstanceOf(NSStackView::class)
            ->and($overlay->native())->toBeInstanceOf(NSView::class)
            ->and($scroll->native())->toBeInstanceOf(NSScrollView::class)
            ->and($split->native())->toBeInstanceOf(NSSplitView::class)
            ->and($tabs->native())->toBeInstanceOf(NSTabView::class)
            ->and($grid->native())->toBeInstanceOf(NSView::class)
            ->and($flow->native())->toBeInstanceOf(NSView::class)
            ->and($fixed->native())->toBeInstanceOf(NSView::class);

        // What a person does to the rest, raised through AppKit's own calls: selections, a date picker
        // sending its action, a divider moved, a page loaded, and clicks sent through NSApp once the
        // application is frontmost and the window key (a click on a window that is not key only makes it key).
        $cv->setStyle(Style::empty()->withMinSize(new Size(220, 80)));
        for ($turn = 0; $turn < 10; $turn++) {
            $windowBridge->commit(0.02);
        }
        $earlier = $toolkitBridge->mailbox()->drain();

        $wv->loadHtml('<html><body>Hi</body></html>');

        $app = NSApplication::sharedApplication();
        $app->setActivationPolicy(NSApplicationActivationPolicy::REGULAR);
        $app->activateIgnoringOtherApps(true);
        $window->nativeWindow()->makeKeyAndOrderFront(null);
        for ($turn = 0; $turn < 60 && !$window->nativeWindow()->isKeyWindow(); $turn++) {
            $windowBridge->commit(0.05);
        }
        expect($window->nativeWindow()->isKeyWindow())->toBeTrue();

        $number = $window->nativeWindow()->windowNumber();
        $click = static function (NSView $view, float $dx = 0.0, float $dy = 0.0, bool $tracked = false) use ($app, $number): void {
            $frame = $view->convertRectToView($view->bounds(), null);
            $point = new NSPoint($frame->x + ($dx > 0.0 ? $dx : $frame->width / 2), $frame->y + ($dy > 0.0 ? $dy : $frame->height / 2));
            $event = static fn(NSEventType $type): NSEvent => NSEvent::mouseEventWithTypeLocationModifierFlagsTimestampWindowNumberContextEventNumberClickCountPressure($type, $point, 0, 0.0, $number, null, 0, 1, 1.0);
            if ($tracked) {
                // A view that tracks the mouse itself reads the release from the queue while it handles the press.
                $app->postEventAtStart($event(NSEventType::LEFT_MOUSE_UP), true);
                $app->sendEvent($event(NSEventType::LEFT_MOUSE_DOWN));
            } else {
                $app->sendEvent($event(NSEventType::LEFT_MOUSE_DOWN));
                $app->sendEvent($event(NSEventType::LEFT_MOUSE_UP));
            }
        };
        $click($clicky->native());
        // The first tile's own view is clicked, wherever the layout put it.
        $cv->collectionView()->layoutSubtreeIfNeeded();
        $tile = $cv->collectionView()->itemAtIndexPath(NSIndexPath::indexPathForItemInSection(0, 0));
        $tileFrame = $tile?->view()->convertRectToView($tile->view()->bounds(), null);
        expect($tile)->not->toBeNull()
            ->and($tileFrame->width)->toBe(120.0)
            ->and($tileFrame->height)->toBe(80.0);
        $click($tile->view(), tracked: true);
        $tree->outlineView()->selectRowIndexesByExtendingSelection(NSIndexSet::indexSetWithIndex(1), false);
        $list->tableView()->selectRowIndexesByExtendingSelection(NSIndexSet::indexSetWithIndex(1), false);
        $dp->native()->setDateValue(NSDate::dateWithTimeIntervalSince1970((float) (new DateTimeImmutable('2026-12-25 12:00:00'))->getTimestamp()));
        $dp->native()->sendActionTo($dp->native()->action(), $dp->native()->target());
        $split->native()->setPositionOfDividerAtIndex(120.0, 0);

        $byPath = [];
        for ($turn = 0; $turn < 100 && !isset($byPath[$wv->path()]); $turn++) {
            $windowBridge->commit(0.05);
            foreach ($toolkitBridge->mailbox()->drain() as $m) {
                $byPath[$m->path ?? ''][] = $m::class;
            }
        }

        expect($byPath[$clicky->path()] ?? [])->toBe([PrimitiveClicked::class])
            ->and($byPath[$cv->path()] ?? [])->toBe([ItemActivated::class])
            ->and($byPath[$tree->path()] ?? [])->toBe([NodeSelected::class])
            ->and($tree->selected())->toBe('child1')
            ->and($byPath[$list->path()] ?? [])->toBe([ItemActivated::class])
            ->and($list->selected())->toBe('r2')
            ->and($byPath[$dp->path()] ?? [])->toBe([DateChanged::class])
            ->and($dp->date()->format('Y-m-d'))->toBe('2026-12-25')
            ->and($byPath[$split->path()] ?? [])->toContain(SplitMoved::class)
            ->and($byPath[$wv->path()] ?? [])->toBe([WebViewLoaded::class]);

        // G4: Title, resize, focus, close-request refusal
        $kit->setTitle('Renamed AppKit');
        expect($window->nativeWindow()->title())->toBe('Renamed AppKit');

        $windowBridge->commit(0.01);
        $window->nativeWindow()->setContentSize(new NSSize(600.0, 480.0));
        $windowBridge->commit(0.01);

        $window->nativeWindow()->makeKeyAndOrderFront(null);
        $windowBridge->commit(0.05);
        $isKey = $window->nativeWindow()->isKeyWindow();

        // Ask the window to close through AppKit's own performClose:
        $window->nativeWindow()->performClose(null);
        expect($window->status())->toBe(ProvisioningStatus::HYBRID);

        $mail = array_merge($earlier, $toolkitBridge->mailbox()->drain());
        // Window mail drained while waiting for the page load carries no path.
        $classes = array_merge(array_map(static fn(object $m): string => $m::class, $mail), $byPath[''] ?? []);
        expect($input->value())->toBe('typed')->and($area->value())->toBe('typed body')->and($table->selectedRow())->toBe(0)->and($tabs->selected())->toBe(0);
        // The application was made frontmost above, so the window is key and the focus notice came.
        expect($isKey)->toBeTrue()->and($classes)->toContain(WindowFocused::class);

        expect($classes)->toContain(ButtonClicked::class)
            ->and($classes)->toContain(TextChanged::class)
            ->and($classes)->toContain(RowSelected::class)
            ->and($classes)->toContain(TabSelected::class)
            ->and($classes)->toContain(Toggled::class)
            ->and($classes)->toContain(WindowResized::class)
            ->and($classes)->toContain(WindowCloseRequested::class);

        // A video and a recording, muted, play with their controls to the end. AVKit's own button pauses
        // the player without the widget being asked.
        $recording = tempnam(sys_get_temp_dir(), 'recording');
        rename($recording, $recording.'.wav');
        $recording .= '.wav';
        file_put_contents($recording, 'RIFF'.pack('V', 16036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            .'data'.pack('V', 16000).str_repeat("\0", 16000));

        $media = $root->column('media', spacing: 6);
        $video = $media->video('clip', dirname(__DIR__).'/Fixtures/red-then-blue.mp4');
        $video->setMuted(true)->setControls(true)->play();
        $audio = $media->audio('talk', $recording);
        expect($audio->native()->isHidden())->toBeTrue();
        $audio->setMuted(true)->setControls(true)->play();
        $missing = $media->video('missing', '/no/such/film.mp4');

        $heard = [];
        $until = static function (object $widget, string $class) use ($windowBridge, $toolkitBridge, &$heard): void {
            for ($turn = 0; $turn < 500 && !in_array($class, $heard[$widget->path()] ?? [], true); $turn++) {
                $windowBridge->commit(0.02);
                foreach ($toolkitBridge->mailbox()->drain() as $m) {
                    $heard[$m->path ?? ''][] = $m::class;
                }
            }
        };

        if (extension_loaded('avkit')) {
            $until($video, VideoPlaying::class);
            AVPlayerView::fromPointer($video->native()->pointer())->player()->pause();
            $until($video, VideoPaused::class);
            expect($video->isPlaying())->toBeFalse()
                ->and($video->duration())->toBe(1.0)
                ->and($audio->native()->isHidden())->toBeFalse()
                ->and(AVPlayerView::fromPointer($audio->native()->pointer())->controlsStyle())->toBe(AVPlayerViewControlsStyle::INLINE)
                ->and($audio->native()->frame()->width)->toBeGreaterThan(0.0)
                ->and($audio->native()->frame()->height)->toBeGreaterThan(0.0);
            $video->seek(0.5)->play();
            $until($video, VideoEnded::class);
            $until($audio, AudioEnded::class);

            expect($heard[$video->path()])->toBe([VideoPlaying::class, VideoPaused::class, VideoPlaying::class, VideoEnded::class])
                ->and($heard[$audio->path()])->toBe([AudioPlaying::class, AudioEnded::class])
                ->and($heard[$missing->path()])->toBe([VideoFailed::class]);
        } else {
            $until($video, VideoFailed::class);
            $until($audio, AudioFailed::class);
            expect($heard[$video->path()])->toBe([VideoFailed::class])
                ->and($heard[$audio->path()])->toBe([AudioFailed::class])
                ->and($video->isPlaying())->toBeFalse()
                ->and($audio->isPlaying())->toBeFalse();
        }

        $window->close();
        expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED);
    } finally {
        if (isset($recording) && is_file($recording)) {
            unlink($recording);
        }
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
