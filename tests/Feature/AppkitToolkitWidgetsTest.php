<?php

use Surface\Contracts\Toolkits\UI\Justify;
use Surface\Contracts\Toolkits\UI\Alignment;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;
use Surface\Contracts\Toolkits\UI\ImageScaling;
use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\NutsAndBolts\Color;
use Surface\Contracts\Toolkits\UI\CollectionItem;
use Surface\Contracts\Toolkits\UI\Corners;
use Surface\Contracts\Toolkits\UI\ListRow;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\FontSpec;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Toolkits\UI\TKTransition;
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

        // The options a view gives a widget, read back from AppKit.
        $go = $root->button('go', 'Go');
        $go->setButtonStyle(ButtonStyle::BORDERLESS)->setIconPosition(IconPosition::TRAILING)->setSymbol('star');
        $help = $root->button('help', '?');
        $help->setButtonStyle(ButtonStyle::HELP);
        expect($go->native()->isBordered())->toBeFalse()
            ->and($go->native()->image())->not->toBeNull()
            ->and($go->native()->imagePosition())->toBe(NSCellImagePosition::IMAGE_TRAILING)
            ->and($btn->native()->isBordered())->toBeTrue()
            ->and($btn->native()->imagePosition())->toBe(NSCellImagePosition::NO_IMAGE)
            ->and($help->native()->bezelStyle())->toBe(NSBezelStyle::HELP_BUTTON)
            ->and($help->native()->title())->toBe('');

        // An icon over the label is drawn at a font larger than the label's, and alone takes the button's color.
        $mark = $root->button('mark', 'Mark');
        $mark->setButtonStyle(ButtonStyle::BORDERLESS)->setIconPosition(IconPosition::ABOVE)->setSymbol('star');
        $over = $mark->native()->fittingSize();
        $mark->setIconPosition(IconPosition::LEADING);
        expect($mark->native()->imagePosition())->toBe(NSCellImagePosition::IMAGE_LEADING)
            ->and($mark->native()->fittingSize()->height)->toBeLessThan($over->height);
        $mark->setIconPosition(IconPosition::ABOVE);
        $mark->setStyle(Style::empty()->withFont(FontSpec::parse('10'))->withColor(Color::hex('#C00000')));
        expect($mark->native()->imagePosition())->toBe(NSCellImagePosition::IMAGE_ABOVE)
            ->and($mark->native()->attributedTitle()->string())->toBe('Mark')
            ->and($mark->native()->fittingSize()->height)->toBeLessThan($over->height)
            ->and($mark->native()->font()->pointSize())->toBeGreaterThan(10.0)
            ->and($mark->native()->contentTintColor())->not->toBeNull();
        $mark->setLabel('Marked')->setEnabled(false);
        expect($mark->native()->attributedTitle()->string())->toBe('Marked')
            ->and($mark->native()->isEnabled())->toBeFalse();
        $mark->setLabel('');
        expect($mark->native()->imagePosition())->toBe(NSCellImagePosition::IMAGE_ONLY);

        // An image view fits, stretches or keeps a picture's size; FILL is a layer that crops it.
        expect($img->native()->imageScaling())->toBe(NSImageScaling::PROPORTIONALLY_UP_OR_DOWN);
        $img->setScaling(ImageScaling::STRETCH);
        expect($img->native()->imageScaling())->toBe(NSImageScaling::AXES_INDEPENDENTLY);
        $img->setScaling(ImageScaling::FILL);
        expect($img->cover()?->contentsGravity())->toBe(kCAGravityResizeAspectFill)
            ->and($img->cover()?->masksToBounds())->toBeTrue()
            ->and($img->native()->image())->toBeNull();
        $img->setScaling(ImageScaling::FIT);
        expect($img->cover())->toBeNull();

        // A text input without its frame, and one that hides what is typed: another field in the same place.
        $input->setBorderless(true);
        expect($input->native()->isBezeled())->toBeFalse()
            ->and($input->native()->drawsBackground())->toBeFalse();
        $input->setBorderless(false);
        $shown = $input->native();
        $input->setSecret(true);
        expect($input->native())->toBeInstanceOf(NSSecureTextField::class)
            ->and($input->native()->stringValue())->toBe($shown->stringValue())
            ->and($input->native()->superview()?->isEqual($root->native()))->toBeTrue()
            ->and($shown->superview())->toBeNull();
        $input->setSecret(false);
        expect($input->native())->not->toBeInstanceOf(NSSecureTextField::class);

        // A search field is AppKit's own, in the same place, and a plain field again when let go of.
        $plain = $input->native();
        $input->setSearch(true);
        expect($input->native())->toBeInstanceOf(NSSearchField::class)
            ->and($input->native()->className())->toBe('NSSearchField')
            ->and($input->native()->sendsWholeSearchString())->toBeTrue()
            ->and($input->native()->stringValue())->toBe($plain->stringValue())
            ->and($input->native()->superview()?->isEqual($root->native()))->toBeTrue()
            ->and($plain->superview())->toBeNull();
        $input->setSearch(false);
        expect($input->native())->not->toBeInstanceOf(NSSearchField::class);

        // Giving up the focus does not submit the field: its cell sends the action on Return alone.
        expect($input->native()->cell()->sendsActionOnEndEditing())->toBeFalse();

        // The field knows when it has the keyboard focus, and when it gave it up.
        expect($input->focused())->toBeFalse();
        $window->nativeWindow()->makeFirstResponder($input->native());
        expect($input->focused())->toBeTrue();
        $window->nativeWindow()->makeFirstResponder(null);
        expect($input->focused())->toBeFalse();

        // A label cut to one line, and let go of again.
        $label->setTruncated(true);
        expect($label->native()->lineBreakMode())->toBe(NSLineBreakMode::TRUNCATING_TAIL)
            ->and($label->native()->maximumNumberOfLines())->toBe(1);
        $label->setTruncated(false);
        expect($label->native()->lineBreakMode())->toBe(NSLineBreakMode::CLIPPING);

        // A scroll view's children are stacked in its document, with its spacing between them.
        $scroll->label('s1', 'First');
        $scroll->label('s2', 'Second');
        $scroll->setSpacing(9);
        $document = $scroll->native()->documentView();
        expect($document)->toBeInstanceOf(NSStackView::class)
            ->and($document->arrangedSubviews())->toHaveCount(2)
            ->and($document->spacing())->toBe(9.0);

        // What is seen counts down from its top, so content shorter than the view sits at the top.
        $scroll->native()->layoutSubtreeIfNeeded();
        expect($scroll->native()->contentView()->isFlipped())->toBeTrue()
            ->and($document->frame()->y)->toBe(0.0)
            ->and($scroll->native()->contentView()->bounds()->y)->toBe(0.0);

        // A column places each child across it by the child's own align, a row gives its children one
        // width when it is homogeneous, and an overlay keeps its first child lowest.
        $start = $root->label('start', 'Start');
        $start->setStyle(Style::empty()->withAlign(Alignment::parse('start')));
        $middle = $root->label('middle', 'Middle');
        $middle->setStyle(Style::empty()->withAlign(Alignment::parse('center')));
        $finish = $root->label('finish', 'End');
        $finish->setStyle(Style::empty()->withAlign(Alignment::parse('end')));
        $wide = $root->label('wide', 'Wide');
        $even = $root->row('even', 4);
        $even->setHomogeneous(true);
        $short = $even->label('short', 'A');
        $long = $even->label('long', 'A much longer label');
        $held = $root->column('held');
        $held->setStyle(Style::empty()->withMinSize(Size::parse([0, 60])));
        $held->setJustify(Justify::CENTER);
        $pill = $held->label('pill', 'NEW');
        // A holder 18 points high, as wide as the window, with room to spare: nothing presses on what is inside it.
        $frame = $root->column('frame');
        $frame->setStyle(Style::empty()->withFill(Fill::HORIZONTAL)->withMinSize(Size::parse([0, 18]))->withMaxSize(Size::parse([0, 18])));
        $shaped = $frame->column('shaped');
        $shaped->setStyle(Style::empty()->withFill(Fill::HORIZONTAL)->withAspectRatio(40.0));
        $capped = $frame->column('capped');
        $capped->setStyle(Style::empty()->withFill(Fill::HORIZONTAL)->withAspectRatio(40.0)->withMaxSize(Size::parse([0, 4])));
        $under = $overlay->label('under', 'Under');
        $over = $overlay->label('over', 'Over');
        $under->moveTo(1);
        $under->moveTo(0);
        for ($turn = 0; $turn < 5; $turn++) {
            $windowBridge->commit(0.02);
        }
        $across = $root->native()->bounds()->width;
        $at = static fn ($primitive) => $primitive->native()->frame();
        expect($at($start)->x)->toBeLessThan(20.0)
            ->and(abs(($at($middle)->x + $at($middle)->width / 2) - $across / 2))->toBeLessThan(2.0)
            ->and($across - ($at($finish)->x + $at($finish)->width))->toBeLessThan(20.0)
            // A view with a shape takes its height from its width; its most height wins over the shape.
            ->and($at($shaped)->width)->toBeGreaterThan($across - 40.0)
            ->and(abs($at($shaped)->height - $at($shaped)->width / 40.0))->toBeLessThan(1.0)
            ->and($at($capped)->height)->toBe(4.0)
            ->and($at($wide)->width)->toBeGreaterThan($across - 40.0)
            ->and(abs($at($short)->width - $at($long)->width))->toBeLessThan(1.0)
            ->and(abs(($at($pill)->y + $at($pill)->height / 2) - $at($held)->height / 2))->toBeLessThan(2.0)
            // A label's frame reaches two points past the text it aligns by.
            ->and(abs($at($under)->x))->toBeLessThan(3.0);
        $stacked = $overlay->native()->subviews();
        expect($stacked[0]->isEqual($under->native()))->toBeTrue()
            ->and($stacked[1]->isEqual($over->native()))->toBeTrue();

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
                ->and(AVPlayerView::fromPointer($audio->native()->subviews()[0]->pointer())->controlsStyle())->toBe(AVPlayerViewControlsStyle::INLINE)
                ->and($audio->native()->frame()->height)->toBe(31.0)
                ->and($audio->native()->frame()->width)->toBeGreaterThan(0.0)
                ->and($audio->native()->frame()->height)->toBeGreaterThan(0.0);

            // The recording's three leftmost control buttons, which go back, play and go on, are each
            // what the mouse finds at their own center.
            $content = $audio->native()->window()->contentView();
            $controls = [];
            $collect = static function (NSView $view) use (&$collect, &$controls): void {
                if ($view instanceof NSButton && !$view->isHiddenOrHasHiddenAncestor()) {
                    $inWindow = $view->convertRectToView($view->bounds(), null);
                    $controls[] = [$inWindow->x, $view, new NSPoint(
                        $inWindow->x + $inWindow->width / 2,
                        $inWindow->y + $inWindow->height / 2,
                    )];
                }
                foreach ($view->subviews() as $inside) {
                    $collect($inside);
                }
            };
            $collect($audio->native());
            usort($controls, static fn(array $one, array $other): int => $one[0] <=> $other[0]);
            $taken = [];
            foreach (array_slice($controls, 0, 3) as [, $control, $center]) {
                $taken[] = $content->hitTest($center)?->pointer() === $control->pointer();
            }
            expect($taken)->toBe([true, true, true]);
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

        // A view shown again fades in, one that slides grows, one that moves comes in from the right: each is caught partway, drawn
        // between where it started and where it ends, and lands where it should.
        $drawn = static fn ($primitive) => $primitive->native()->layer()?->presentationLayer();
        $turn = static function (float $seconds) use ($windowBridge, $kit): void {
            for ($until = microtime(true) + $seconds; microtime(true) < $until;) {
                $windowBridge->commit(0.01);
                $kit->settle();
            }
        };
        $fading = $root->column('fading');
        $fading->label('line', 'Fades');
        $fading->setStyle(Style::empty()->withAppear(new Transition(TKTransition::FADE, 1.0)));
        $sliding = $root->column('sliding');
        $sliding->label('line', 'Slides');
        $sliding->setStyle(Style::empty()->withAppear(new Transition(TKTransition::SLIDE_DOWN, 1.0)));
        $moving = $root->column('moving');
        $moving->label('line', 'Moves');
        $moving->setStyle(Style::empty()->withAppear(new Transition(TKTransition::MOVE_RIGHT, 1.0)));
        $fading->hideAtOnce();
        $sliding->hideAtOnce();
        $moving->hideAtOnce();
        $turn(0.2);
        $fading->setVisible(true);
        $sliding->setVisible(true);
        $moving->setVisible(true);
        $turn(0.5);
        expect($drawn($fading)?->opacity())->toBeGreaterThan(0.02)->toBeLessThan(0.98)
            ->and($drawn($sliding)?->frame()->height)->toBeGreaterThan(0.5)->toBeLessThan($sliding->native()->fittingSize()->height - 0.5)
            // One that moves in is drawn to the right of where it rests, and part transparent, on its way.
            ->and($drawn($moving)?->frame()->x)->toBeGreaterThan($moving->native()->frame()->x + 1.0)
            ->and($drawn($moving)?->opacity())->toBeGreaterThan(0.02)->toBeLessThan(0.98)
            ->and($moving->native()->layer()?->animationKeys())->toBe(['topside.fade', 'topside.move']);
        $turn(0.8);
        expect($drawn($fading)?->opacity())->toBe(1.0)
            ->and($fading->native()->alphaValue())->toBe(1.0)
            ->and($sliding->native()->frame()->height)->toBe($sliding->native()->fittingSize()->height)
            ->and($drawn($moving)?->frame()->x)->toBe($moving->native()->frame()->x)
            ->and($moving->native()->layer()?->animationKeys())->toBeNull();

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
