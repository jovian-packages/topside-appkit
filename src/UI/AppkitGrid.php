<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSView;
use NSGridCell;
use NSGridView;
use Surface\Toolkits\UI\TKGrid;
use Surface\Toolkits\UI\TKPrimitive;

class AppkitGrid extends TKGrid
{
    protected NSGridView $view;

    public function native(): NSGridView { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSGridView::gridViewWithNumberOfColumnsRows(0, 0);
        $this->applySpacing($this->spacing);
    }

    protected function applySpacing(int $spacing): void
    {
        $this->view->setRowSpacing((float) $spacing);
        $this->view->setColumnSpacing((float) $spacing);
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { foreach ($this->children as $child) { $child->setEnabled($enabled); } }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $this->layOut();
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $this->layOut($child);
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->layOut();
    }

    /**
     * Rebuilds the rows from the children in order, `columns` to a row. A short last row is
     * filled with the grid's own empty cell so every row has the same number of cells.
     */
    private function layOut(?TKPrimitive $leaving = null): void
    {
        for ($row = $this->view->numberOfRows() - 1; $row >= 0; $row--) {
            $this->view->removeRowAtIndex($row);
        }

        $views = [];
        foreach ($this->children as $child) {
            $native = $child->native();
            if ($child !== $leaving && $native instanceof NSView) {
                $native->removeFromSuperview();
                $views[] = $native;
            }
        }

        if (!is_null($leaving) && $leaving->native() instanceof NSView) {
            $leaving->native()->removeFromSuperview();
        }

        foreach (array_chunk($views, $this->columns) as $cells) {
            while (count($cells) < $this->columns) {
                $cells[] = NSGridCell::emptyContentView();
            }

            $this->view->addRowWithViews($cells);
        }
    }

    protected function destroyNative(): void { $this->view->removeFromSuperview(); }
}
