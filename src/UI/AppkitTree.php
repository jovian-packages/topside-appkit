<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSIndexSet;
use NSObject;
use NSOutlineView;
use NSRect;
use NSScrollView;
use NSTableColumn;
use NSTextField;
use ObjCDelegate;
use Surface\Toolkits\UI\TKTree;
use Surface\Contracts\Toolkits\UI\TreeNode;

class AppkitTree extends TKTree
{
    protected NSScrollView $scroll;

    protected NSOutlineView $outline;

    protected ?ObjCDelegate $dataSource = null;

    protected ?ObjCDelegate $delegate = null;

    /** @var array<string, array{token: NSObject, node: TreeNode}> */
    protected array $items = [];

    public function native(): NSScrollView
    {
        return $this->scroll;
    }

    public function outlineView(): NSOutlineView
    {
        return $this->outline;
    }

    protected function bootstrapNative(): void
    {
        $this->scroll = NSScrollView::initWithFrame(new NSRect(0, 0, 260, 200));
        $this->scroll->setHasVerticalScroller(true);

        $this->outline = NSOutlineView::initWithFrame(new NSRect(0, 0, 260, 200));
        $this->outline->setHeaderView(null);
        $col = NSTableColumn::initWithIdentifier('tree');
        $col->setTitle('');
        $this->outline->addTableColumn($col);
        $this->outline->setOutlineTableColumn($col);

        $this->dataSource = new ObjCDelegate('NSOutlineViewDataSource');
        $this->dataSource->on('outlineView:numberOfChildrenOfItem:', function ($ov, ?NSObject $item): int {
            if (is_null($item)) {
                return count($this->nodes);
            }
            $node = $this->nodeForToken($item);

            return is_null($node) ? 0 : count($node->children);
        });
        $this->dataSource->on('outlineView:child:ofItem:', function ($ov, int $index, ?NSObject $item): ?NSObject {
            $list = is_null($item) ? $this->nodes : ($this->nodeForToken($item)?->children ?? []);
            $child = $list[$index] ?? null;

            return is_null($child) ? null : $this->tokenForNode($child);
        });
        $this->dataSource->on('outlineView:isItemExpandable:', function ($ov, ?NSObject $item): bool {
            $node = is_null($item) ? null : $this->nodeForToken($item);

            return !is_null($node) && $node->children !== [];
        });

        $this->delegate = new ObjCDelegate('NSOutlineViewDelegate');
        $this->delegate->on('outlineView:viewForTableColumn:item:', function ($ov, $col, NSObject $item): NSTextField {
            $node = $this->nodeForToken($item);

            return NSTextField::labelWithString($node?->label ?? '');
        });
        $this->delegate->on('outlineViewSelectionDidChange:', function (): void {
            $row = $this->outline->selectedRow();
            if ($row >= 0) {
                $item = $this->outline->itemAtRow($row);
                $node = is_null($item) ? null : $this->nodeForToken($item);
                if (!is_null($node)) {
                    $this->nodeSelected($node->id);
                }
            }
        });

        $this->outline->setDataSource($this->dataSource);
        $this->outline->setDelegate($this->delegate);
        $this->scroll->setDocumentView($this->outline);

        $this->applyNodes($this->nodes);
    }

    protected function applyNodes(array $nodes): void
    {
        $this->items = [];
        $this->indexNodes($nodes);
        $this->outline->reloadData();
        foreach ($this->items as $entry) {
            if ($entry['node']->expanded) {
                $this->outline->expandItem($entry['token']);
            }
        }
    }

    protected function applySelected(?string $id): void
    {
        if (is_null($id) || !isset($this->items[$id])) {
            $this->outline->deselectAll(null);

            return;
        }

        $row = $this->outline->rowForItem($this->items[$id]['token']);
        if ($row >= 0) {
            $this->outline->selectRowIndexesByExtendingSelection(NSIndexSet::indexSetWithIndex($row), false);
        }
    }

    protected function applyVisible(bool $visible): void
    {
        $this->scroll->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->outline->setEnabled($enabled);
    }

    protected function destroyNative(): void
    {
        $this->outline->setDataSource(null);
        $this->outline->setDelegate(null);
        $this->dataSource = null;
        $this->delegate = null;
        $this->items = [];
        $this->scroll->removeFromSuperview();
    }

    /**
     * @param list<TreeNode> $nodes
     */
    private function indexNodes(array $nodes): void
    {
        foreach ($nodes as $node) {
            $this->tokenForNode($node);
            if ($node->children !== []) {
                $this->indexNodes($node->children);
            }
        }
    }

    private function tokenForNode(TreeNode $node): NSObject
    {
        if (!isset($this->items[$node->id])) {
            $this->items[$node->id] = [
                'token' => NSTextField::labelWithString($node->id),
                'node' => $node,
            ];
        } else {
            $this->items[$node->id]['node'] = $node;
        }

        return $this->items[$node->id]['token'];
    }

    private function nodeForToken(NSObject $token): ?TreeNode
    {
        foreach ($this->items as $entry) {
            if ($entry['token'] === $token) {
                return $entry['node'];
            }
        }

        return null;
    }
}
