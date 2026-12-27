<?php

namespace Jovian\UIToolkits\Appkit\Toolkits;

use NSURL;
use Closure;
use NSView;
use NSPoint;
use NSWindow;
use NSTextView;
use NSPasteboard;
use NSDragOperation;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\Appkit\Concerns\CountsFromTheTop;

/**
 * Files dragged over one window and dropped on it. AppKit reports a drag to the window, which hands it to
 * its delegate, and this finds the primitive it is for: the innermost under the pointer that takes files.
 * The window is registered for file URLs only while a primitive in it accepts them.
 *
 * A drag comes here as the pasteboard that holds its files, the pointer in the window's base coordinates and
 * the operations its source allows, which is all that is read from AppKit's own description of it.
 */
final class FileDrops
{
    use CountsFromTheTop;

    /** @var array<string, array{primitive: TKPrimitive, view: NSView, own: list<string>}> each primitive that accepts files, by uuid, with the types its view took by itself */
    private array $accepting = [];

    /** The primitive the drag is over. */
    private ?TKPrimitive $target = null;

    /** How many files the drag carries. */
    private int $count = 0;

    /** @var array{view: NSTextView, own: list<string>}|null the window's text editor, let go of the types it takes by itself while it is over a primitive that accepts files */
    private ?array $editor = null;

    /** Looks every turn, while a primitive accepts files, for a view AppKit has registered for drops by itself. */
    private readonly Closure $settle;

    /**
     * @param Closure(): void $heard called when a drag gave a primitive something to post, since AppKit
     *                               reports one while the application waits for its next event
     */
    public function __construct(
        private readonly NSWindow $window,
        private readonly Closure $heard,
    ) {
        $this->settle = function (): void {
            $this->mindViews();
            $this->mindEditor();
        };
    }

    /**
     * Has files dropped on a primitive reach it. AppKit gives a drag to the uppermost view registered for it,
     * so a view that takes drops by itself, as a text view or a web view does, is let go of them while its
     * primitive accepts files. Asked again for the same primitive, what its view took before is forgotten.
     */
    public function accept(TKPrimitive $primitive, NSView $view): void
    {
        if ($this->accepting === []) {
            $this->window->registerForDraggedTypes([NSPasteboardTypeFileURL]);
            $primitive->kit()->onSettle($this->settle);
        }

        $this->accepting[$primitive->uuid()] = ['primitive' => $primitive, 'view' => $view, 'own' => []];
        $this->mindViews();
    }

    /**
     * Files dropped on a primitive no longer reach it, and its view takes by itself what it did before.
     */
    public function forget(TKPrimitive $primitive): void
    {
        $entry = $this->accepting[$primitive->uuid()] ?? null;
        if (is_null($entry)) {
            return;
        }

        unset($this->accepting[$primitive->uuid()]);

        if ($entry['own'] !== []) {
            $entry['view']->registerForDraggedTypes($entry['own']);
        }

        if ($this->target === $primitive) {
            $this->target = null;
        }

        $this->mindEditor();

        if ($this->accepting === []) {
            $this->window->unregisterDraggedTypes();
            $primitive->kit()->forgetSettle($this->settle);
        }
    }

    /**
     * Lets the view of each primitive that accepts files go of the types it is registered for by itself, and
     * keeps them for when it no longer does. AppKit registers a text view a while after it is in a window.
     */
    private function mindViews(): void
    {
        foreach ($this->accepting as $uuid => $entry) {
            $own = $entry['view']->registeredDraggedTypes();

            if ($own !== []) {
                $entry['view']->unregisterDraggedTypes();
                $this->accepting[$uuid]['own'] = $own;
            }
        }
    }

    /**
     * AppKit lays one text view of the window over whichever field is being typed in, and registers it for
     * drops as it does. Over a field whose primitive accepts files it is let go of them, and it has them back
     * once it is over another. The field it is over is its delegate.
     */
    private function mindEditor(): void
    {
        $editor = $this->window->firstResponder();
        $field = ($editor instanceof NSTextView) ? $editor->delegate() : null;
        $over = $field instanceof NSView
            && array_any($this->accepting, static fn (array $entry): bool => $entry['primitive']->native() === $field);

        if (!$over && $this->editor) {
            $this->editor['view']->registerForDraggedTypes($this->editor['own']);
            $this->editor = null;
        }

        if ($over && ($own = $editor->registeredDraggedTypes()) !== []) {
            $editor->unregisterDraggedTypes();
            $this->editor = ['view' => $editor, 'own' => $own];
        }
    }

    /**
     * A drag came over the window. Its files are counted once, here: AppKit reports its moves many times.
     *
     * @param int $allowed NSDragOperation bits, what the source allows
     */
    public function entered(NSPasteboard $files, NSPoint $inWindow, int $allowed): NSDragOperation
    {
        $this->count = count($this->paths($files));

        return $this->moved($inWindow, $allowed);
    }

    /**
     * How many files the drag over the window carries.
     */
    public function count(): int
    {
        return $this->count;
    }

    /**
     * The drag moved, or rests: AppKit asks again while it does, so what changed under it is noticed. Answers
     * what a drop there would do; NONE is how AppKit shows that it would be refused.
     */
    public function moved(NSPoint $inWindow, int $allowed): NSDragOperation
    {
        $operation = ($this->count > 0) ? $this->operation($allowed) : NSDragOperation::NONE;
        [$target, $view] = ($operation === NSDragOperation::NONE) ? [null, null] : $this->under($inWindow);

        $before = $this->target;

        if ($before !== $target) {
            $before?->filesLeft();
            $target?->filesEntered(...[...$this->pointIn($view, $inWindow), $this->count]);
            $this->target = $target;
        } else {
            $target?->filesMoved(...$this->pointIn($view, $inWindow));
        }

        $this->wake($before ?? $target);

        return is_null($target) ? NSDragOperation::NONE : $operation;
    }

    /**
     * The drag went off the window, or ended over it with nothing dropped.
     */
    public function left(): void
    {
        $this->target?->filesLeft();
        $this->wake($this->target);
        $this->target = null;
        $this->count = 0;
    }

    /**
     * The files were let go over the window. Answers whether a primitive took them.
     */
    public function dropped(NSPasteboard $files, NSPoint $inWindow, int $allowed): bool
    {
        $paths = $this->paths($files);
        $this->count = count($paths);
        $this->moved($inWindow, $allowed);
        $target = $this->target;
        $taken = $target?->filesDropped($paths, ...$this->pointIn($target->native(), $inWindow)) ?? false;

        $this->wake($target);
        $this->target = null;
        $this->count = 0;

        return $taken;
    }

    /**
     * The innermost view under a point whose primitive takes files now, with that primitive.
     *
     * @return array{TKPrimitive, NSView}|array{null, null}
     */
    private function under(NSPoint $inWindow): array
    {
        $hit = $this->window->contentView()?->hitTest($inWindow);

        while ($hit instanceof NSView) {
            $found = array_find(
                $this->accepting,
                static fn (array $entry): bool => ($entry['primitive']->native() === $hit) && $entry['primitive']->takesFiles(),
            );

            if ($found) {
                return [$found['primitive'], $hit];
            }

            $hit = $hit->superview();
        }

        return [null, null];
    }

    /**
     * What a drop does, of what the source allows: the files stay where they are and their paths are read.
     * Moving or deleting is never answered, since the source could then remove them.
     */
    private function operation(int $allowed): NSDragOperation
    {
        return array_find(
            [NSDragOperation::COPY, NSDragOperation::LINK, NSDragOperation::GENERIC],
            static fn (NSDragOperation $operation): bool => ($allowed & $operation->value) !== 0,
        ) ?? NSDragOperation::NONE;
    }

    /**
     * The path of each file and folder, in the pasteboard's order. One that is gone has none.
     *
     * @return list<string>
     */
    private function paths(NSPasteboard $files): array
    {
        $urls = $files->readObjectsForClassesOptions(['NSURL'], [NSPasteboardURLReadingFileURLsOnlyKey => true]) ?? [];

        return array_values(array_filter(
            array_map(static fn (NSURL $url): ?string => $url->path(), $urls),
            static fn (?string $path): bool => !is_null($path),
        ));
    }

    /**
     * Says that a drag was heard when what a primitive was told of left mail waiting.
     */
    private function wake(?TKPrimitive $told): void
    {
        if (($told?->kit()->mailbox()->pending() ?? 0) > 0) {
            ($this->heard)();
        }
    }
}
