<?php

namespace Jovian\UIToolkits\Appkit\Toolkits;

use NSRect;
use NSSize;
use NSView;
use Closure;
use NSWindow;
use NSApplication;
use NSWindowStyleMask;
use NSBackingStoreType;
use NSLayoutConstraint;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\Dialogs\NativeDialog;

/**
 * A column that holds a view, as a sheet on a window. AppKit hands the thread back once the sheet has slid
 * in, and again once it has gone, so the application's loop turns while it is open.
 */
final class AppkitDialog implements NativeDialog
{
    private readonly NSWindow $sheet;

    private readonly NSView $view;

    /** @var list<NSLayoutConstraint> what holds the content small while it is asked for its size */
    private readonly array $small;

    /** The size the content last asked for. */
    private ?NSSize $asked = null;

    private bool $begun = false;

    /**
     * @param NSWindow $over the window the sheet is on
     * @param Closure(self): void $closed called once the sheet is gone
     */
    public function __construct(
        private readonly NSWindow $over,
        TKColumn $content,
        private readonly Closure $closed,
    ) {
        $this->sheet = NSWindow::initWithContentRectStyleMaskBackingDefer(
            new NSRect(0, 0, 100, 100), NSWindowStyleMask::TITLED, NSBackingStoreType::BUFFERED, false,
        );
        $this->sheet->setReleasedWhenClosed(false);
        $this->sheet->setAutorecalculatesKeyViewLoop(true);

        $this->view = $content->native();
        $this->sheet->setContentView($this->view);

        // Under what a control resists being squeezed with, 750, and over the 200 a child that fills asks for
        // all the room there is with, which would answer with a sheet wider than any screen.
        $this->small = [
            $this->view->widthAnchor()->constraintEqualToConstant(0.0),
            $this->view->heightAnchor()->constraintEqualToConstant(0.0),
        ];
        foreach ($this->small as $constraint) {
            $constraint->setPriority(480.0);
        }
    }

    /** The sheet's own window, which its content is in from the start. */
    public function window(): NSWindow
    {
        return $this->sheet;
    }

    public function isOn(NSWindow $window): bool
    {
        return $this->begun && $this->over->isEqual($window);
    }

    public function show(?TKPrimitive $focus): void
    {
        $this->fit();
        $view = $focus?->native();

        if ($view instanceof NSView) {
            $this->sheet->setInitialFirstResponder($view);
        }

        $this->begun = true;
        $this->over->beginSheetCompletionHandler($this->sheet, null);
    }

    public function fit(): void
    {
        NSLayoutConstraint::activateConstraints($this->small);
        $size = $this->view->fittingSize();
        NSLayoutConstraint::deactivateConstraints($this->small);

        if (($size->width !== $this->asked?->width) || ($size->height !== $this->asked?->height)) {
            $this->asked = $size;
            $this->sheet->setContentSize($size);
        }
    }

    /**
     * AppKit leaves the application with no key window as a sheet that was key goes, so the keyboard is given
     * back to the window under it.
     */
    public function close(): void
    {
        if ($this->begun) {
            $key = $this->sheet->isKeyWindow() || !is_null($this->sheet->attachedSheet());
            $this->over->endSheet($this->sheet);
            $this->begun = false;

            if ($key && NSApplication::sharedApplication()->isActive()) {
                $this->over->makeKeyWindow();
            }
        }

        $this->sheet->setContentView(null);
        ($this->closed)($this);
    }
}
