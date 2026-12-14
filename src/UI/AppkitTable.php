<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSIndexSet;
use NSRect;
use NSScrollView;
use NSTableColumn;
use NSTableView;
use NSTextField;
use ObjCDelegate;
use Surface\Toolkits\UI\TKTable;
use Surface\Contracts\Toolkits\UI\TableColumn;

class AppkitTable extends TKTable
{
    protected NSScrollView $scroll;

    protected NSTableView $table;

    protected ?ObjCDelegate $dataSource = null;

    protected ?ObjCDelegate $delegate = null;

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
        $this->scroll = NSScrollView::initWithFrame(new NSRect(0, 0, 300, 200));
        $this->scroll->setHasVerticalScroller(true);

        $this->table = NSTableView::initWithFrame(new NSRect(0, 0, 300, 200));
        $this->table->setAllowsEmptySelection(true);

        $this->dataSource = new ObjCDelegate('NSTableViewDataSource');
        $this->dataSource->on('numberOfRowsInTableView:', fn(): int => count($this->rows));

        $this->delegate = new ObjCDelegate('NSTableViewDelegate');
        $this->delegate->on('tableView:viewForTableColumn:row:', function ($tv, NSTableColumn $col, int $row): NSTextField {
            $colId = $col->identifier();
            $text = (string) ($this->rows[$row][$colId] ?? '');

            return NSTextField::labelWithString($text);
        });
        $this->delegate->on('tableViewSelectionDidChange:', function (): void {
            $selected = $this->table->selectedRow();
            if ($selected >= 0) {
                $this->rowSelected($selected);
            }
        });

        $this->table->setDataSource($this->dataSource);
        $this->table->setDelegate($this->delegate);
        $this->scroll->setDocumentView($this->table);

        $this->applyColumns($this->columns);
        $this->table->reloadData();
    }

    protected function applyColumns(array $columns): void
    {
        foreach ($this->table->tableColumns() as $existing) {
            $this->table->removeTableColumn($existing);
        }

        foreach ($columns as $col) {
            if (!$col instanceof TableColumn) {
                continue;
            }
            $nativeCol = NSTableColumn::initWithIdentifier($col->id);
            $nativeCol->setTitle($col->title);
            if (!is_null($col->width)) {
                $nativeCol->setWidth((float) $col->width);
            }
            $this->table->addTableColumn($nativeCol);
        }
        $this->table->reloadData();
    }

    protected function applyRows(array $rows): void
    {
        $this->table->reloadData();
    }

    protected function applySelectedRow(?int $index): void
    {
        if (is_null($index) || $index < 0 || $index >= count($this->rows)) {
            $this->table->deselectAll(null);
        } else {
            $this->table->selectRowIndexesByExtendingSelection(NSIndexSet::indexSetWithIndex($index), false);
        }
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
        $this->dataSource = null;
        $this->delegate = null;
        $this->scroll->removeFromSuperview();
    }
}
