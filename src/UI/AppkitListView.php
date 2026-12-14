<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSIndexSet;
use NSRect;
use NSScrollView;
use NSTableColumn;
use NSTableView;
use NSTextField;
use ObjCDelegate;
use ObjCTarget;
use Surface\Toolkits\UI\TKListView;
use Surface\Contracts\Toolkits\UI\ListRow;

class AppkitListView extends TKListView
{
    protected NSScrollView $scroll;

    protected NSTableView $table;

    protected ?ObjCDelegate $dataSource = null;

    protected ?ObjCDelegate $delegate = null;

    protected ?ObjCTarget $doubleTarget = null;

    public function native(): NSScrollView
    {
        return $this->scroll;
    }

    public function tableView(): NSTableView
    {
        return $this->table;
    }

    protected function bootstrapNative(): void
    {
        $this->scroll = NSScrollView::initWithFrame(new NSRect(0, 0, 260, 200));
        $this->scroll->setHasVerticalScroller(true);

        $this->table = NSTableView::initWithFrame(new NSRect(0, 0, 260, 200));
        $this->table->setHeaderView(null);
        $col = NSTableColumn::initWithIdentifier('row');
        $col->setTitle('');
        $this->table->addTableColumn($col);

        $this->dataSource = new ObjCDelegate('NSTableViewDataSource');
        $this->dataSource->on('numberOfRowsInTableView:', fn(): int => count($this->rows));

        $this->delegate = new ObjCDelegate('NSTableViewDelegate');
        $this->delegate->on('tableView:viewForTableColumn:row:', function ($tv, $col, int $row): NSTextField {
            $item = $this->rows[$row] ?? null;
            $label = $item instanceof ListRow
                ? (is_null($item->subtitle) ? $item->title : "{$item->title} — {$item->subtitle}")
                : '';

            return NSTextField::labelWithString($label);
        });
        $this->delegate->on('tableViewSelectionDidChange:', function (): void {
            $idx = $this->table->selectedRow();
            if ($idx >= 0 && isset($this->rows[$idx])) {
                $this->activated($this->rows[$idx]->id);
            }
        });

        $this->doubleTarget = new ObjCTarget(function (): void {
            $idx = $this->table->clickedRow();
            if ($idx < 0) {
                $idx = $this->table->selectedRow();
            }
            if ($idx >= 0 && isset($this->rows[$idx])) {
                $this->activated($this->rows[$idx]->id);
            }
        });

        $this->table->setDataSource($this->dataSource);
        $this->table->setDelegate($this->delegate);
        $this->table->setTarget($this->doubleTarget);
        $this->table->setDoubleAction(ObjCTarget::ACTION);
        $this->scroll->setDocumentView($this->table);

        $this->table->reloadData();
    }

    protected function applyRows(array $rows): void
    {
        $this->table->reloadData();
    }

    protected function applySelected(?string $id): void
    {
        if (is_null($id)) {
            $this->table->deselectAll(null);

            return;
        }

        foreach ($this->rows as $idx => $row) {
            if ($row->id === $id) {
                $this->table->selectRowIndexesByExtendingSelection(NSIndexSet::indexSetWithIndex($idx), false);

                return;
            }
        }
        $this->table->deselectAll(null);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->scroll->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->table->setEnabled($enabled);
    }

    protected function destroyNative(): void
    {
        $this->table->setDataSource(null);
        $this->table->setDelegate(null);
        $this->table->setTarget(null);
        $this->dataSource = null;
        $this->delegate = null;
        $this->doubleTarget = null;
        $this->scroll->removeFromSuperview();
    }
}
