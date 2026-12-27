<?php

namespace Jovian\UIToolkits\Appkit\UI\Concerns;

use NSView;
use NSRect;
use NSStackView;
use NSEdgeInsets;
use NSLayoutAttribute;
use NSLayoutConstraint;
use NSLayoutConstraintOrientation;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Align;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\Justify;

/**
 * How a column, a row or a scroll view's content places its children, over an NSStackView that
 * lays them out along its axis.
 *
 * A stack view aligns every arranged view the same way across its axis, and holds that alignment
 * more firmly than a constraint of a child's own. So the stack view is given no alignment, and
 * each child is placed across the axis by constraints of its own: stretched from edge to edge when
 * it fills across or says nothing, and at the start, the center or the end when its `align` says
 * so. Along the axis a child's margin is added to the space between it and its neighbors, and the
 * first and last child's outer margins to the stack view's edge insets.
 *
 * A child that fills along the axis is asked to be longer than any window, at a priority of 200:
 * above the hugging of 1 that filling gives it and its stack, so it takes the spare room, and below
 * the 250 a stack that does not fill hugs its content with, so that stack is not widened.
 */
trait ArrangesChildren
{
    /** The padding asked of the column or row itself, before any child's margin is added to it. */
    protected ?Insets $inset = null;

    /** @var array<string, array{0: string, 1: list<NSLayoutConstraint>}> each placed child's placement and constraints, by uuid */
    protected array $across = [];

    /** @var list<NSLayoutConstraint> what holds every child to the first one's length, when they share the axis evenly */
    protected array $even = [];

    /** @var list<NSLayoutConstraint> what holds the children in the middle or at the end of the axis */
    protected array $held = [];

    /** @var list<NSView> two views that are never seen, one before the children and one after, kept the same length to center them */
    protected array $guides = [];

    /** Whether children run down the stack (a column) or along it (a row). */
    abstract protected function runsDown(): bool;

    /**
     * Whether every child is given the same length along the axis. A row that is homogeneous says so.
     */
    protected function sharesEvenly(): bool
    {
        return false;
    }

    /**
     * Where the children are held along the axis when there is room to spare. A column or a row
     * that is justified says so.
     */
    protected function holdsAt(): Justify
    {
        return Justify::START;
    }

    /** The stack view the children are arranged in. */
    abstract protected function stack(): NSStackView;

    /**
     * The padding of the column or row itself. Children are placed again, since they are placed
     * inside it.
     */
    public function pad(Insets $padding): void
    {
        $this->inset = $padding;
        $this->arrange();
    }

    /**
     * Places one child by its style as it is now, and spaces the stack again around it.
     */
    public function placeChild(TKPrimitive $child): void
    {
        $this->arrange();
    }

    /**
     * Places a child whose view has been replaced by another: its old constraints are let go
     * first, since they held the old view.
     */
    public function placeAgain(TKPrimitive $child): void
    {
        $this->unplace($child->uuid());
        $this->arrange();
    }

    /**
     * Places every child across the axis and spaces them along it. A child placed as it already is
     * keeps its constraints.
     */
    public function arrange(): void
    {
        $stack = $this->stack();
        $stack->setAlignment(NSLayoutAttribute::NOT_AN_ATTRIBUTE);

        $inset = $this->inset ?? new Insets();
        /** @var list<TKPrimitive> $children */
        $children = array_values(array_filter(
            $this->children,
            static fn (TKPrimitive $child): bool => $child->native() instanceof NSView,
        ));

        $first = $children[0] ?? null;
        $last = $children === [] ? null : $children[count($children) - 1];
        $down = $this->runsDown();

        // The outer margins of the first and the last child are the stack's own edges.
        $stack->setEdgeInsets(new NSEdgeInsets(
            (float) ($inset->top + ($down ? ($first?->style()->margin?->top ?? 0) : 0)),
            (float) ($inset->left + ($down ? 0 : ($first?->style()->margin?->left ?? 0))),
            (float) ($inset->bottom + ($down ? ($last?->style()->margin?->bottom ?? 0) : 0)),
            (float) ($inset->right + ($down ? 0 : ($last?->style()->margin?->right ?? 0))),
        ));

        $kept = [];
        foreach ($children as $i => $child) {
            $kept[$child->uuid()] = true;
            $this->placeAcross($child, $inset);

            $next = $children[$i + 1] ?? null;
            if (!is_null($next)) {
                $margin = $child->style()->margin;
                $after = $next->style()->margin;
                $gap = $down
                    ? ($margin?->bottom ?? 0) + ($after?->top ?? 0)
                    : ($margin?->right ?? 0) + ($after?->left ?? 0);
                $stack->setCustomSpacingAfterView((float) ($this->spacing + $gap), $child->native());
            }
        }

        foreach (array_keys($this->across) as $uuid) {
            if (!isset($kept[$uuid])) {
                $this->unplace($uuid);
            }
        }

        $this->hold($first, $last, $inset);

        NSLayoutConstraint::deactivateConstraints($this->even);
        $this->even = [];
        if ($this->sharesEvenly() && !is_null($first)) {
            $length = static fn (TKPrimitive $child) => $down ? $child->native()->heightAnchor() : $child->native()->widthAnchor();
            foreach (array_slice($children, 1) as $child) {
                $same = $length($child)->constraintEqualToAnchor($length($first));
                $same->setPriority(999.0);
                $this->even[] = $same;
            }
            NSLayoutConstraint::activateConstraints($this->even);
        }
    }

    /**
     * Holds the children where the stack's justify says. A stack view packs its arranged views at
     * the start of its axis, less firmly than a constraint of 999. At the end, the last child is
     * tied to the stack's end. In the middle, the room before the first child and the room after
     * the last are measured by two views that are never seen, and kept the same.
     */
    private function hold(?TKPrimitive $first, ?TKPrimitive $last, Insets $inset): void
    {
        NSLayoutConstraint::deactivateConstraints($this->held);
        $this->held = [];

        $justify = $this->holdsAt();
        if ($justify === Justify::START || is_null($first) || is_null($last)) {
            return;
        }

        $stack = $this->stack();
        $down = $this->runsDown();
        $start = static fn (NSView $view) => $down ? $view->topAnchor() : $view->leadingAnchor();
        $end = static fn (NSView $view) => $down ? $view->bottomAnchor() : $view->trailingAnchor();
        $length = static fn (NSView $view) => $down ? $view->heightAnchor() : $view->widthAnchor();
        [$before, $after] = $down ? [(float) $inset->top, (float) $inset->bottom] : [(float) $inset->left, (float) $inset->right];

        if ($justify === Justify::END) {
            $this->held = [$end($last->native())->constraintEqualToAnchorConstant($end($stack), -$after)];
        } else {
            if ($this->guides === []) {
                foreach ([0, 1] as $i) {
                    $guide = NSView::initWithFrame(new NSRect(0, 0, 0, 0));
                    $guide->setTranslatesAutoresizingMaskIntoConstraints(false);
                    $guide->setHidden(true);
                    $stack->addSubview($guide);
                    $this->guides[] = $guide;
                }
            }
            [$lead, $trail] = $this->guides;

            $this->held = [
                $start($lead)->constraintEqualToAnchorConstant($start($stack), $before),
                $end($lead)->constraintEqualToAnchor($start($first->native())),
                $start($trail)->constraintEqualToAnchor($end($last->native())),
                $end($trail)->constraintEqualToAnchorConstant($end($stack), -$after),
                $length($lead)->constraintEqualToAnchor($length($trail)),
            ];
        }

        foreach ($this->held as $constraint) {
            $constraint->setPriority(999.0);
        }
        NSLayoutConstraint::activateConstraints($this->held);
    }

    /**
     * Lets go of a child's constraints, as it leaves the stack.
     */
    protected function unplace(string $uuid): void
    {
        if (isset($this->across[$uuid])) {
            NSLayoutConstraint::deactivateConstraints($this->across[$uuid][1]);
            unset($this->across[$uuid]);
        }
    }

    private function placeAcross(TKPrimitive $child, Insets $inset): void
    {
        $style = $child->style();
        $margin = $style->margin ?? new Insets();
        $down = $this->runsDown();

        $fills = $down
            ? ($style->fill === Fill::BOTH || $style->fill === Fill::HORIZONTAL)
            : ($style->fill === Fill::BOTH || $style->fill === Fill::VERTICAL);
        $grows = $down
            ? ($style->fill === Fill::BOTH || $style->fill === Fill::VERTICAL)
            : ($style->fill === Fill::BOTH || $style->fill === Fill::HORIZONTAL);
        $align = $down ? $style->align?->horizontal : $style->align?->vertical;

        // A column stretches a child that says nothing from edge to edge, so a row of it lights
        // up whole and a label has a width to wrap to; a row centers one, as AppKit's own controls sit.
        $place = match (true) {
            $align === Align::FILL, $fills && (is_null($align) || $align === Align::START) => 'stretch',
            !is_null($align) => $align->value,
            default => $down ? 'stretch' : 'center',
        };
        // A child that fills across but is aligned to the center or the end is as wide as it is let be
        // (a maximum size stops it) and sits where its align says.
        $wide = $fills && $place !== 'stretch';

        [$before, $after] = $down
            ? [(float) ($inset->left + $margin->left), (float) ($inset->right + $margin->right)]
            : [(float) ($inset->top + $margin->top), (float) ($inset->bottom + $margin->bottom)];

        $signature = "{$place}|{$before}|{$after}|".($grows ? 'grows' : 'rests').($wide ? '|wide' : '');
        $uuid = $child->uuid();
        if (isset($this->across[$uuid]) && $this->across[$uuid][0] === $signature) {
            return;
        }
        $this->unplace($uuid);

        $stack = $this->stack();
        /** @var NSView $view */
        $view = $child->native();
        $view->setTranslatesAutoresizingMaskIntoConstraints(false);

        // A child stretched across is the stack's size there, so it lets go of its own: held at the 250 a
        // view hugs its content with, it would pull the stack, and what the stack fills, in to its size.
        $axis = $down ? NSLayoutConstraintOrientation::HORIZONTAL : NSLayoutConstraintOrientation::VERTICAL;
        $hugs = ($place === 'stretch' || $wide) ? 1.0 : 250.0;
        $view->setContentHuggingPriorityForOrientation($hugs, $axis);
        if ($view instanceof NSStackView) {
            $view->setHuggingPriorityForOrientation($hugs, $axis);
        }

        [$viewStart, $viewEnd, $viewCenter, $stackStart, $stackEnd, $stackCenter] = $down
            ? [$view->leadingAnchor(), $view->trailingAnchor(), $view->centerXAnchor(), $stack->leadingAnchor(), $stack->trailingAnchor(), $stack->centerXAnchor()]
            : [$view->topAnchor(), $view->bottomAnchor(), $view->centerYAnchor(), $stack->topAnchor(), $stack->bottomAnchor(), $stack->centerYAnchor()];

        // Whatever its place, a child stays inside the stack, which is at least as large across as the child.
        $constraints = [
            $viewStart->constraintGreaterThanOrEqualToAnchorConstant($stackStart, $before),
            $viewEnd->constraintLessThanOrEqualToAnchorConstant($stackEnd, -$after),
        ];

        $soft = match ($place) {
            'stretch' => [
                $viewStart->constraintEqualToAnchorConstant($stackStart, $before),
                $viewEnd->constraintEqualToAnchorConstant($stackEnd, -$after),
            ],
            Align::CENTER->value => [$viewCenter->constraintEqualToAnchorConstant($stackCenter, ($before - $after) / 2)],
            Align::END->value => [$viewEnd->constraintEqualToAnchorConstant($stackEnd, -$after)],
            default => [$viewStart->constraintEqualToAnchorConstant($stackStart, $before)],
        };

        // Just under required: a size the child is held to (a maximum width) wins, and the child keeps its start.
        foreach ($soft as $i => $constraint) {
            $constraint->setPriority(999.0 - $i);
            $constraints[] = $constraint;
        }

        if ($grows) {
            $long = ($down ? $view->heightAnchor() : $view->widthAnchor())->constraintEqualToConstant(100000.0);
            $long->setPriority(200.0);
            $constraints[] = $long;
        }

        if ($wide) {
            $broad = ($down ? $view->widthAnchor() : $view->heightAnchor())->constraintEqualToConstant(100000.0);
            $broad->setPriority(200.0);
            $constraints[] = $broad;
        }

        NSLayoutConstraint::activateConstraints($constraints);
        $this->across[$uuid] = [$signature, $constraints];
    }
}
