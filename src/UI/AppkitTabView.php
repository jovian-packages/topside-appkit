<?php

namespace Jovian\UIToolkits\Appkit\UI;

use Closure;
use NSView;
use NSRect;
use NSTabView;
use NSTabPosition;
use NSStackView;
use NSTabViewItem;
use ObjCDelegate;
use NSLayoutConstraint;
use NSTabViewBorderType;
use NSLayoutConstraintOrientation;
use Surface\Toolkits\UI\TKTabView;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Tab;

/**
 * Pages in an NSTabView. With titles it is AppKit's own, tabs and all.
 *
 * AppKit's tabs have no close button and cannot be dragged. A tab view that manages its tabs is a view with a
 * bar of its own above an NSTabView that shows neither tabs nor a border and only holds the pages. The order
 * is the bar's alone: an item stays where it was added and is selected by its page's name, so no page is taken
 * out and put back because another moved.
 */
class AppkitTabView extends TKTabView
{
    protected NSView $view;

    protected NSTabView $pages;

    protected ?AppkitTabBar $bar = null;

    protected ?ObjCDelegate $delegate = null;

    /** @var array<string, NSTabViewItem> */
    protected array $tabItems = [];

    private ?Closure $settle = null;

    /**
     * The NSTabView, or the view that holds it under its bar.
     */
    public function native(): NSView { return $this->view; }

    public function pages(): NSTabView { return $this->pages; }

    /**
     * The bar of a tab view that manages its tabs, and null for one with titles.
     */
    public function bar(): ?AppkitTabBar { return $this->bar; }

    protected function bootstrapNative(): void
    {
        $this->pages = NSTabView::initWithFrame(new NSRect(0, 0, 300, 200));

        if ($this->managed) {
            $this->bootstrapBar();
        } else {
            $this->view = $this->pages;
            $this->delegate = new ObjCDelegate('NSTabViewDelegate');
            $this->delegate->on('tabView:didSelectTabViewItem:', function ($tv, ?NSTabViewItem $item): void {
                $index = array_search($item?->identifier(), array_map(strval(...), array_keys($this->children)), true);

                if ($index !== false) {
                    $this->tabChanged($index);
                }
            });
            $this->pages->setDelegate($this->delegate);
        }
    }

    /**
     * The border is asked about only once there are no tabs, so the position is set first.
     */
    private function bootstrapBar(): void
    {
        $this->pages->setTabPosition(NSTabPosition::NONE);
        $this->pages->setTabViewBorderType(NSTabViewBorderType::NONE);
        $this->pages->setTranslatesAutoresizingMaskIntoConstraints(false);

        $this->bar = new AppkitTabBar(
            $this->tabPressed(...),
            function (string $name, int $place): void {
                $this->tabDropped($this->children[$name], $place);
                $this->bar->arrange($this->pageNames());
            },
            fn (string $name) => $this->closePressed($this->children[$name]),
        );
        $bar = $this->bar->native();

        $this->view = NSView::initWithFrame(new NSRect(0, 0, 300, 234));
        $this->view->addSubview($bar);
        $this->view->addSubview($this->pages);

        NSLayoutConstraint::activateConstraints([
            $bar->topAnchor()->constraintEqualToAnchor($this->view->topAnchor()),
            $bar->leadingAnchor()->constraintEqualToAnchor($this->view->leadingAnchor()),
            $bar->trailingAnchor()->constraintEqualToAnchor($this->view->trailingAnchor()),
            $this->pages->topAnchor()->constraintEqualToAnchor($bar->bottomAnchor()),
            $this->pages->leadingAnchor()->constraintEqualToAnchor($this->view->leadingAnchor()),
            $this->pages->trailingAnchor()->constraintEqualToAnchor($this->view->trailingAnchor()),
            $this->pages->bottomAnchor()->constraintEqualToAnchor($this->view->bottomAnchor()),
        ]);

        $this->settle = fn () => $this->bar?->settle();
        $this->kit->onSettle($this->settle);
    }

    private function tabPressed(string $name): void
    {
        $index = (int) array_search($name, $this->pageNames(), true);

        if ($this->isEnabled() && ($index !== $this->selected)) {
            $this->applySelected($index);
            $this->tabChanged($index);
        }
    }

    protected function applySelected(int $index): void
    {
        $name = $this->pageNames()[$index] ?? null;

        if (!is_null($name) && isset($this->tabItems[$name])) {
            if ($this->pages->selectedTabViewItem()?->identifier() !== $name) {
                $this->pages->selectTabViewItemWithIdentifier($name);
            }

            $this->bar?->select($name);
            $this->showTabs();
        }
    }

    protected function applyTitles(array $titles): void
    {
        foreach ($this->pageNames() as $index => $name) {
            if (isset($this->tabItems[$name], $titles[$index])) {
                $this->tabItems[$name]->setLabel($titles[$index]);
            }
        }
    }

    protected function applyTab(TKPrimitive $page, Tab $tab): bool
    {
        $this->showTabs();

        return true;
    }

    protected function applyClosable(bool $closable): bool
    {
        $this->showTabs();

        return true;
    }

    protected function applyReorderable(bool $reorderable): bool
    {
        $this->bar->setReorderable($reorderable && $this->isEnabled());

        return true;
    }

    /**
     * Shows each tab in the bar as it is now.
     */
    private function showTabs(): void
    {
        foreach ($this->bar ? $this->children : [] as $name => $page) {
            $tab = $this->tabOf($page);
            $this->bar->show($name, $tab, $this->isClosable() && $tab->closable, $this->isEnabled());
        }
    }

    /**
     * @return list<string>
     */
    private function pageNames(): array
    {
        return array_map(strval(...), array_keys($this->children));
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }

    protected function applyEnabled(bool $enabled): void
    {
        foreach ($this->children as $child) { $child->setEnabled($enabled); }
        $this->bar?->setReorderable($enabled && $this->isReorderable());
        $this->showTabs();
    }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof NSView) {
            $index = count($this->tabItems);
            $item = NSTabViewItem::initWithIdentifier($child->name());
            $item->setLabel($this->titles[$index] ?? $child->name());
            $item->setView($this->bar ? $this->holding($native) : $native);
            $this->tabItems[$child->name()] = $item;
            $this->bar?->add($child->name());
            $this->bar?->arrange($this->pageNames());
            $this->pages->addTabViewItem($item);
        }
    }

    /**
     * A plain view with a page in it from edge to edge. An NSTabView sizes the view of an item it selects at
     * once, but one placed by constraints, as a page is, only at the next layout. The page yields its far
     * edges when its content needs more room than there is.
     */
    private function holding(NSView $page): NSView
    {
        $holder = NSView::initWithFrame(new NSRect(0, 0, 300, 200));
        $holder->addSubview($page);
        $page->setTranslatesAutoresizingMaskIntoConstraints(false);

        // The page is as large as the tab view. Held to its content at the 250 a stack begins with, it would
        // pull a tab view that fills in to its own size, and each page to another one.
        foreach ([NSLayoutConstraintOrientation::HORIZONTAL, NSLayoutConstraintOrientation::VERTICAL] as $axis) {
            $page->setContentHuggingPriorityForOrientation(1.0, $axis);
            if ($page instanceof NSStackView) {
                $page->setHuggingPriorityForOrientation(1.0, $axis);
            }
        }

        $far = [
            $page->trailingAnchor()->constraintEqualToAnchor($holder->trailingAnchor()),
            $page->bottomAnchor()->constraintEqualToAnchor($holder->bottomAnchor()),
        ];
        foreach ($far as $edge) {
            $edge->setPriority(999.0);
        }

        NSLayoutConstraint::activateConstraints([
            $page->topAnchor()->constraintEqualToAnchor($holder->topAnchor()),
            $page->leadingAnchor()->constraintEqualToAnchor($holder->leadingAnchor()),
            ...$far,
        ]);

        return $holder;
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $item = $this->tabItems[$child->name()] ?? null;
        if (!is_null($item)) {
            $this->pages->removeTabViewItem($item);
            $this->bar?->remove($child->name());
            $this->bar?->arrange($this->pageNames());
            unset($this->tabItems[$child->name()]);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $item = $this->tabItems[$child->name()] ?? null;

        if ($this->bar) {
            $this->bar->arrange($this->pageNames());
        } elseif (!is_null($item)) {
            $this->pages->removeTabViewItem($item);
            $this->pages->insertTabViewItemAtIndex($item, $index);
        }
    }

    protected function destroyNative(): void
    {
        if (!is_null($this->settle)) {
            $this->kit->forgetSettle($this->settle);
            $this->settle = null;
        }

        $this->bar?->release();
        $this->bar = null;
        $this->pages->setDelegate(null);
        $this->delegate = null;
        $this->view->removeFromSuperview();
    }
}
