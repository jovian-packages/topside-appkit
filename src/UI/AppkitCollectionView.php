<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSCollectionView;
use NSCollectionViewFlowLayout;
use NSCollectionViewItem;
use NSIndexPath;
use NSRect;
use NSScrollView;
use NSSize;
use NSTextAlignment;
use NSTextField;
use NSView;
use ObjCDelegate;
use Surface\Toolkits\UI\TKCollectionView;

class AppkitCollectionView extends TKCollectionView
{
    protected NSScrollView $scroll;

    protected NSCollectionView $collection;

    protected ?ObjCDelegate $dataSource = null;

    protected ?ObjCDelegate $delegate = null;

    public function native(): NSScrollView
    {
        return $this->scroll;
    }

    public function collectionView(): NSCollectionView
    {
        return $this->collection;
    }

    protected function bootstrapNative(): void
    {
        $this->scroll = NSScrollView::initWithFrame(new NSRect(0, 0, 300, 200));
        $this->scroll->setHasVerticalScroller(true);

        $layout = NSCollectionViewFlowLayout::init();
        $layout->setItemSize(new NSSize(120.0, 80.0));
        $layout->setMinimumInteritemSpacing(8.0);
        $layout->setMinimumLineSpacing(8.0);

        $this->collection = NSCollectionView::initWithFrame(new NSRect(0, 0, 300, 200));
        $this->collection->setCollectionViewLayout($layout);
        $this->collection->setSelectable(true);
        $this->collection->registerClassForItemWithIdentifier('NSCollectionViewItem', 'item');

        $this->dataSource = new ObjCDelegate('NSCollectionViewDataSource');
        $this->dataSource->on('numberOfSectionsInCollectionView:', fn(): int => 1);
        $this->dataSource->on('collectionView:numberOfItemsInSection:', fn(): int => count($this->items));
        $this->dataSource->on('collectionView:itemForRepresentedObjectAtIndexPath:', function (NSCollectionView $cv, NSIndexPath $path): NSCollectionViewItem {
            $item = $cv->makeItemWithIdentifierForIndexPath('item', $path);
            $data = $this->items[$path->item()] ?? null;
            // The tile is a view of the tile's size holding its label, so the whole tile takes the
            // click; a bare label as the item's view stays only as big as its text.
            $tile = NSView::initWithFrame(new NSRect(0, 0, 120, 80));
            $label = NSTextField::labelWithString($data?->title ?? '');
            $label->setAlignment(NSTextAlignment::CENTER);
            $label->setFrame(new NSRect(0, 32, 120, 16));
            $tile->addSubview($label);
            $item->setView($tile);

            return $item;
        });

        $this->delegate = new ObjCDelegate('NSCollectionViewDelegate');
        $this->delegate->on('collectionView:didSelectItemsAtIndexPaths:', function ($cv, $paths): void {
            $selected = $this->collection->selectionIndexPaths();
            if ($selected !== []) {
                $idx = $selected[0]->item();
                if (isset($this->items[$idx])) {
                    $this->activated($this->items[$idx]->id);
                }
            }
        });

        $this->collection->setDataSource($this->dataSource);
        $this->collection->setDelegate($this->delegate);
        $this->scroll->setDocumentView($this->collection);

        $this->collection->reloadData();
    }

    protected function applyItems(array $items): void
    {
        $this->collection->reloadData();
    }

    protected function applySelected(?string $id): void
    {
        if (is_null($id)) {
            $this->collection->setSelectionIndexPaths([]);

            return;
        }

        foreach ($this->items as $idx => $item) {
            if ($item->id === $id) {
                $this->collection->setSelectionIndexPaths([NSIndexPath::indexPathForItemInSection($idx, 0)]);

                return;
            }
        }
        $this->collection->setSelectionIndexPaths([]);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->scroll->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->collection->setSelectable($enabled);
    }

    protected function destroyNative(): void
    {
        $this->collection->setDataSource(null);
        $this->collection->setDelegate(null);
        $this->dataSource = null;
        $this->delegate = null;
        $this->scroll->removeFromSuperview();
    }
}
