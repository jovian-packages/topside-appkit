<?php

namespace Jovian\UIToolkits\Appkit\UI;

use Closure;
use NSRect;
use NSView;
use NSEvent;
use NSPoint;
use NSObject;
use NSStackView;
use NSEdgeInsets;
use NSScrollView;
use NSLayoutConstraint;
use NSNotificationCenter;
use NSStackViewDistribution;
use Surface\Contracts\Toolkits\UI\Tab;
use Jovian\UIToolkits\Appkit\Concerns\CountsFromTheTop;
use Jovian\UIToolkits\Appkit\Concerns\ReadsPointerEvents;

/**
 * The bar of a tab view that manages its tabs: a tab for each page, by the page's name, as wide as one
 * another. They get narrower together as more are opened, and once they are at their least width the bar
 * scrolls sideways.
 *
 * It decides nothing: a press, a drop and a close are the tab view's to answer.
 */
final class AppkitTabBar
{
    use CountsFromTheTop;
    use ReadsPointerEvents;

    private NSScrollView $view;

    /** The document of the scroll view: the tabs, in their order. */
    private NSStackView $row;

    /** @var array<string, AppkitTab> */
    private array $tabs = [];

    /** @var list<string> the order the tabs are shown in: during a drag, not the order of the pages */
    private array $order = [];

    private bool $reorderable = false;

    /** @var array{name: string, x: float, moved: bool}|null the press being followed, and where it was in the row */
    private ?array $press = null;

    /** The tab to bring into sight once the window is laid out. */
    private ?string $wanted = null;

    /** The selected tab, kept in sight as the bar changes. */
    private ?string $selected = null;

    /** @var list<NSObject> what watches the bar and the row change size */
    private array $observers = [];

    /**
     * @param Closure(string): void $pressed called with the name of the page whose tab is pressed
     * @param Closure(string, int): void $dropped called with the name of the page whose tab was dragged, and the place it was let go at
     * @param Closure(string): void $closed called with the name of the page whose close button was pressed
     */
    public function __construct(
        private readonly Closure $pressed,
        private readonly Closure $dropped,
        private readonly Closure $closed,
    ) {
        $this->view = NSScrollView::initWithFrame(new NSRect(0, 0, 100, 34));
        $this->view->setTranslatesAutoresizingMaskIntoConstraints(false);
        $this->view->setDrawsBackground(false);

        $this->row = NSStackView::stackViewWithViews([]);
        $this->row->setDistribution(NSStackViewDistribution::FILL_EQUALLY);
        $this->row->setSpacing(4.0);
        $this->row->setEdgeInsets(new NSEdgeInsets(4.0, 4.0, 4.0, 4.0));
        $this->view->setDocumentView($this->row);

        // Wished for more than a tab's full width, and less than its least one.
        $clip = $this->view->contentView();
        $fits = $this->row->trailingAnchor()->constraintLessThanOrEqualToAnchor($clip->trailingAnchor());
        $fits->setPriority(240.0);

        NSLayoutConstraint::activateConstraints([
            $this->view->heightAnchor()->constraintEqualToConstant(34.0),
            $this->row->topAnchor()->constraintEqualToAnchor($clip->topAnchor()),
            $this->row->bottomAnchor()->constraintEqualToAnchor($clip->bottomAnchor()),
            $this->row->leadingAnchor()->constraintEqualToAnchor($clip->leadingAnchor()),
            $fits,
        ]);

        foreach ([$clip, $this->row] as $sized) {
            $sized->setPostsFrameChangedNotifications(true);
            $this->observers[] = NSNotificationCenter::defaultCenter()->addObserverForNameObjectQueueUsingBlock(
                NSViewFrameDidChangeNotification, $sized, null, function (): void { $this->wanted ??= $this->selected; },
            );
        }
    }

    public function native(): NSScrollView
    {
        return $this->view;
    }

    public function tab(string $name): ?AppkitTab
    {
        return $this->tabs[$name] ?? null;
    }

    /**
     * @return list<string> the names of the pages, in the order their tabs are shown
     */
    public function order(): array
    {
        return $this->order;
    }

    public function setReorderable(bool $reorderable): void
    {
        $this->reorderable = $reorderable;
        $this->endDrag();
    }

    public function add(string $name): void
    {
        $tab = $this->tabs[$name] = new AppkitTab(fn () => ($this->closed)($name));
        $tab->hear(
            fn (NSEvent $event): bool => $this->down($name, $event),
            fn (NSEvent $event): bool => $this->dragged($name, $event),
            fn (): bool => $this->up($name),
            $this->scrolled(...),
        );

        $this->order[] = $name;
        $this->row->addArrangedSubview($tab->view);
    }

    public function remove(string $name): void
    {
        $this->endDrag();
        $this->tabs[$name]->release();
        unset($this->tabs[$name]);
        $this->order = array_values(array_diff($this->order, [$name]));
        $this->wanted = $this->wanted === $name ? null : $this->wanted;
        $this->selected = $this->selected === $name ? null : $this->selected;
    }

    public function show(string $name, Tab $tab, bool $closable, bool $enabled): void
    {
        $this->tabs[$name]->show($tab, $closable, $name === $this->selected, $enabled);
    }

    public function select(string $name): void
    {
        $this->selected = $name;
        $this->wanted = $name;
    }

    /**
     * Puts the tabs in the order of their pages. A drag that goes on has lost the order it began from, so it
     * ends.
     *
     * @param list<string> $names
     */
    public function arrange(array $names): void
    {
        $this->endDrag();

        foreach ($names as $place => $name) {
            if (($this->order[$place] ?? null) !== $name) {
                $this->place($name, $place);
            }
        }
    }

    /**
     * Brings the tab that was asked for into sight, once the bar has a size. Called as the window settles.
     */
    public function settle(): void
    {
        if (!is_null($this->wanted) && !is_null($this->view->window())) {
            $this->reveal($this->wanted);

            // Laying the window out can change the bar's size, which asks for the same tab again.
            $this->wanted = null;
        }
    }

    public function release(): void
    {
        foreach ($this->observers as $observer) {
            NSNotificationCenter::defaultCenter()->removeObserver($observer);
        }

        foreach ($this->tabs as $tab) {
            $tab->release();
        }

        [$this->observers, $this->tabs, $this->order, $this->press] = [[], [], [], null];
        $this->view->removeFromSuperview();
    }

    private function down(string $name, NSEvent $event): bool
    {
        [$x] = $this->pointIn($this->row, $event->locationInWindow());
        $this->press = ['name' => $name, 'x' => $x, 'moved' => false];
        ($this->pressed)($name);

        return true;
    }

    /**
     * AppKit sends the drags and the release to the view that got the press, wherever the pointer has gone.
     * The tab goes to the place of the tab nearest the pointer, and the bar scrolls along at its edges.
     */
    private function dragged(string $name, NSEvent $event): bool
    {
        if (!$this->reorderable || ($this->press['name'] ?? null) !== $name) {
            return true;
        }

        [$x] = $this->pointIn($this->row, $event->locationInWindow());

        // An unsteady click is no drag.
        if ($this->press['moved'] || (abs($x - $this->press['x']) >= 4.0)) {
            $this->press['moved'] = true;
            $this->tabs[$name]->view->setAlphaValue(0.6);
            $place = $this->nearest($x);

            if ($this->order[$place] !== $name) {
                $this->place($name, $place);
            }

            $this->reveal($name);
        }

        return true;
    }

    private function up(string $name): bool
    {
        $moved = $this->press['moved'] ?? false;
        $place = (int) array_search($name, $this->order, true);
        $this->endDrag();

        if ($moved) {
            ($this->dropped)($name, $place);
        }

        return true;
    }

    private function endDrag(): void
    {
        if ($this->press) {
            $this->tabs[$this->press['name']]->view->setAlphaValue(1.0);
            $this->press = null;
        }
    }

    private function nearest(float $x): int
    {
        $away = array_map(function (string $name) use ($x): float {
            $frame = $this->tabs[$name]->view->frame();

            return abs($frame->x + $frame->width / 2 - $x);
        }, $this->order);

        return (int) array_search(min($away), $away, true);
    }

    /**
     * A view that is arranged already is moved by being inserted again, and stays in the hierarchy.
     */
    private function place(string $name, int $place): void
    {
        $others = array_values(array_diff($this->order, [$name]));
        array_splice($others, $place, 0, [$name]);
        $this->order = $others;
        $this->row->insertArrangedSubviewAtIndex($this->tabs[$name]->view, $place);
    }

    /**
     * A wheel that turns only up and down scrolls the bar sideways. Anything else is the scroll view's, or
     * goes on to what is around the bar while every tab is in sight.
     */
    private function scrolled(NSEvent $event): bool
    {
        [$dx, $dy, $precise] = $this->scrollDistance($event);
        $sideways = ($dy !== 0.0) && ($dx === 0.0) && ($this->hidden() > 0.0);

        if ($sideways) {
            // A line of a wheel is the 10 points an NSScrollView scrolls by one.
            $this->scrollTo($this->view->contentView()->bounds()->x - $dy * ($precise ? 1.0 : 10.0));
        }

        return $sideways;
    }

    private function reveal(string $name): void
    {
        ($this->view->window()?->contentView() ?? $this->view)->layoutSubtreeIfNeeded();

        $tab = $this->tabs[$name]->view->frame();
        $seen = $this->view->contentView()->bounds();

        // With the room there is at the ends of the row, 4 points.
        $this->scrollTo(max(min($seen->x, $tab->x - 4.0), $tab->x + $tab->width + 4.0 - $seen->width));
    }

    /**
     * How much of the row does not fit in the bar, in points.
     */
    private function hidden(): float
    {
        return max(0.0, $this->row->frame()->width - $this->view->contentView()->bounds()->width);
    }

    private function scrollTo(float $x): void
    {
        $clip = $this->view->contentView();
        $x = max(0.0, min($x, $this->hidden()));

        if ($x !== $clip->bounds()->x) {
            $clip->scrollToPoint(new NSPoint($x, $clip->bounds()->y));
            $this->view->reflectScrolledClipView($clip);
        }
    }
}
