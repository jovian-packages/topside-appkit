<?php

namespace Jovian\UIToolkits\Appkit\Toolkits;

use NSNumber;
use CAMediaTimingFunction;
use CABasicAnimation;
use CALayer;
use NSTimer;
use Closure;
use NSAlert;
use NSAlertStyle;
use NSAnimationContext;
use NSAppearance;
use NSApplication;
use NSButton;
use NSClickGestureRecognizer;
use NSColor;
use NSCursor;
use NSDateFormatter;
use NSEdgeInsets;
use NSLocale;
use NSEvent;
use NSEventMask;
use NSFont;
use NSLayoutConstraint;
use NSLayoutConstraintOrientation;
use NSLineBreakMode;
use NSObject;
use NSPoint;
use NSRect;
use NSOpenPanel;
use NSPasteboard;
use UTType;
use NSSavePanel;
use NSStackView;
use NSTextAlignment;
use NSTextField;
use NSURL;
use NSView;
use NSWindow;
use NSWorkspace;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\UI\TKPrimitive as BasePrimitive;
use Jovian\UIToolkits\Appkit\Menus\AppkitContextMenu;
use Jovian\UIToolkits\Appkit\Windowing\AppkitWindow;
use Jovian\UIToolkits\Appkit\UI\AppkitButton;
use Jovian\UIToolkits\Appkit\UI\AppkitCanvas;
use Jovian\UIToolkits\Appkit\UI\AppkitOverlay;
use Jovian\UIToolkits\Appkit\UI\AppkitScrollView;
use Jovian\UIToolkits\Appkit\UI\AppkitColumn;
use Jovian\UIToolkits\Appkit\UI\AppkitRow;
use ObjCObserver;
use ObjCTarget;
use CACornerMask;
use Surface\NutsAndBolts\Color;
use Surface\Toolkits\ToolkitAPI;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Jovian\UIToolkits\Appkit\Concerns\GivesBackTheKeyboard;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\AlertStyle;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\UI\Align;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\FontWeight;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKLabel;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\TKTransition;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Windowing\MixedFunctionWindow;

class AppkitToolkitAPI extends ToolkitAPI
{
    use GivesBackTheKeyboard;

    /** @var array<string, list<NSLayoutConstraint>> */
    protected array $sizeConstraints = [];

    /** @var array<string, array{recognizer: NSClickGestureRecognizer, target: ObjCTarget}> */
    protected array $clickWatchers = [];

    /** @var array<string, array{view: NSView, cursor: Cursor}> each view with a cursor style; DEFAULT for a canvas that has a cursor of its own */
    protected array $cursorViews = [];

    /** The cursor last set for a style, or DEFAULT once the pointer went off its view. */
    protected Cursor $cursorShown = Cursor::DEFAULT;

    /** @var array<string, NSObject> */
    protected array $cursorMonitors = [];

    /** @var array<string, NSLayoutConstraint> */
    protected array $transitionConstraints = [];

    /** @var array<string, array{0: NSTimer, 1: ObjCTarget}> a transition's start waiting for its frame, by the view's uuid */
    protected array $transitionStarts = [];

    /** @var array<string, CALayer> the layer a view's fade or move runs on, by the view's uuid */
    protected array $transitionLayers = [];

    /** @var array<string, array{0: ObjCObserver, 1: NSWindow}> what observes each window's appearance, by the window's name */
    protected array $appearanceWatches = [];

    protected ?AppkitContextMenu $contextMenu = null;

    protected ?AppkitClipboard $clipboard = null;

    protected ?AppkitTrash $trash = null;

    /** @var array<string, AppkitDialog> each dialog there is, by the uuid of the column that is its content */
    protected array $dialogs = [];

    /**
     * @param NSPasteboard|null $pasteboard what the clipboard is; null for the general one, which every
     *                                      application shares
     */
    public function __construct(
        protected ?NSPasteboard $pasteboard = null,
    ) {}

    public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $nativeWindow = $window->nativeWindow();
        $nativeView = $content->native();

        if ($nativeWindow instanceof NSWindow && $nativeView instanceof NSView) {
            $nativeWindow->setContentView($nativeView);
            $this->installCursorMonitor($window->name(), $nativeWindow);
        }
    }

    public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $this->removeCursorMonitor($window->name());

        $nativeWindow = $window->nativeWindow();
        if ($nativeWindow instanceof NSWindow) {
            $nativeWindow->setContentView(NSView::initWithFrame(new NSRect(0, 0, 0, 0)));
        }
    }

    /**
     * Set on the window alone. The sheets, panels and alerts on it take it from there.
     */
    public function applyAppearance(MixedFunctionWindow $window, Appearance $appearance): bool
    {
        $nativeWindow = $window->nativeWindow();

        if (!$nativeWindow instanceof NSWindow) {
            return false;
        }

        $nativeWindow->setAppearance(match ($appearance) {
            Appearance::LIGHT => NSAppearance::appearanceNamed(NSAppearanceNameAqua),
            Appearance::DARK => NSAppearance::appearanceNamed(NSAppearanceNameDarkAqua),
            Appearance::SYSTEM => null,
        });

        return true;
    }

    /**
     * AppKit has a name for each variant, increased contrast and vibrancy among them, and every dark one
     * says so in it.
     */
    public function shownAppearance(MixedFunctionWindow $window): ?Appearance
    {
        $name = $window->nativeWindow()?->effectiveAppearance()->name();

        return match (true) {
            is_null($name) => null,
            str_contains($name, 'Dark') => Appearance::DARK,
            default => Appearance::LIGHT,
        };
    }

    /**
     * Observes the window's effectiveAppearance, which AppKit changes with the window's own appearance, with
     * the application's and with the system's. The last comes from the run loop with no event, so the wait
     * for the next event is ended.
     */
    public function watchAppearance(MixedFunctionWindow $window, ?Closure $changed): void
    {
        [$observer, $observed] = $this->appearanceWatches[$window->name()] ?? [null, null];
        $observer?->stop($observed, 'effectiveAppearance', 0);
        unset($this->appearanceWatches[$window->name()]);

        $nativeWindow = $window->nativeWindow();

        if (!is_null($changed) && $nativeWindow instanceof NSWindow) {
            $observer = new ObjCObserver(static function () use ($window, $changed): void {
                $changed();

                if ($window instanceof AppkitWindow) {
                    $window->endWait();
                }
            });
            $observer->observe($nativeWindow, 'effectiveAppearance', ObjCObserver::OPTION_NEW, 0);
            $this->appearanceWatches[$window->name()] = [$observer, $nativeWindow];
        }
    }

    public function bringForward(MixedFunctionWindow $window): bool
    {
        $nativeWindow = $window->nativeWindow();

        if (!$nativeWindow instanceof NSWindow) {
            return false;
        }

        if ($nativeWindow->isMiniaturized()) {
            $nativeWindow->deminiaturize(null);
        }

        $nativeWindow->makeKeyAndOrderFront(null);

        return true;
    }

    public function makeDialog(MixedFunctionWindow $window, TKColumn $content): ?AppkitDialog
    {
        $over = $window->nativeWindow();
        $uuid = $content->uuid();

        if (!$over instanceof NSWindow || !$content->native() instanceof NSView) {
            return null;
        }

        $dialog = new AppkitDialog($over, $content, function () use ($uuid): void {
            $this->removeCursorMonitor($uuid);
            unset($this->dialogs[$uuid]);
        });
        $this->dialogs[$uuid] = $dialog;
        $this->installCursorMonitor($uuid, $dialog->window());

        return $dialog;
    }

    /**
     * The window a primitive is in, or will be once its content is mounted: a dialog's sheet, or the
     * window its Kit is for.
     */
    public function windowFor(TKPrimitive $primitive): ?NSWindow
    {
        return ($this->dialogs[self::rootOf($primitive)->uuid()] ?? null)?->window() ?? $primitive->kit()->window()->nativeWindow();
    }

    /**
     * Clicks the default button of the content a primitive is in, if it has one that can be clicked.
     */
    public function pressDefault(TKPrimitive $from): void
    {
        self::button(self::rootOf($from), static fn (ButtonRole $role): bool => $role->isDefault())?->native()->performClick(null);
    }

    /**
     * Clicks the button that both Return and Escape press, in the content a primitive is in, and says whether
     * there was one. An NSButton has one key, which is Return for such a button, so Escape comes here.
     */
    public function pressDefaultCancel(TKPrimitive $from): bool
    {
        $button = self::button(self::rootOf($from), static fn (ButtonRole $role): bool => $role === ButtonRole::DEFAULT_CANCEL);
        $button?->native()->performClick(null);

        return !is_null($button);
    }

    private static function rootOf(TKPrimitive $primitive): TKPrimitive
    {
        while (!is_null($parent = $primitive->parent())) {
            $primitive = $parent;
        }

        return $primitive;
    }

    /**
     * The first button shown and enabled whose role is asked for.
     *
     * @param Closure(ButtonRole): bool $wanted
     */
    private static function button(TKPrimitive $primitive, Closure $wanted): ?AppkitButton
    {
        if (!$primitive->isVisible() || !$primitive->isEnabled()) {
            return null;
        }

        if ($primitive instanceof AppkitButton) {
            return $wanted($primitive->role()) ? $primitive : null;
        }

        foreach ($primitive instanceof TKPrimitiveGroup ? $primitive->children() : [] as $child) {
            if (!is_null($button = self::button($child, $wanted))) {
                return $button;
            }
        }

        return null;
    }

    /**
     * What a panel or an alert for a window is a sheet on: the dialog open over it, since AppKit would keep
     * one begun on the window itself until that dialog has gone.
     */
    private function sheetHost(MixedFunctionWindow $window): ?NSWindow
    {
        $native = $window->nativeWindow();

        if (!$native instanceof NSWindow) {
            return null;
        }

        return array_find($this->dialogs, static fn (AppkitDialog $dialog): bool => $dialog->isOn($native))?->window() ?? $native;
    }

    public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void
    {
        $view = $primitive->native();
        if (!$view instanceof NSView) {
            return;
        }

        $uuid = $primitive->uuid();

        if ($style->minSize !== $before->minSize || $style->maxSize !== $before->maxSize || $style->aspectRatio !== $before->aspectRatio) {
            $this->applySizeConstraints($uuid, $view, $style);
        }

        if ($style->fill !== $before->fill || $style->align !== $before->align || $style->margin !== $before->margin) {
            $this->applyPlacement($primitive, $view, $style);
        }

        if ($style->padding !== $before->padding && !is_null($style->padding)) {
            if ($primitive instanceof AppkitColumn || $primitive instanceof AppkitRow) {
                // A column and a row place their children inside their padding, so they are told of it.
                $primitive->pad($style->padding);
            } elseif ($view instanceof NSStackView) {
                $p = $style->padding;
                $view->setEdgeInsets(new NSEdgeInsets((float) $p->top, (float) $p->left, (float) $p->bottom, (float) $p->right));
            }
        }

        if (
            $style->background !== $before->background
            || $style->cornerRadius !== $before->cornerRadius
            || $style->border !== $before->border
            || $style->clip !== $before->clip
        ) {
            $this->applyLayerStyle($primitive, $view, $style);
        }

        if ($style->font !== $before->font && !is_null($style->font)) {
            $weight = match ($style->font->weight) {
                FontWeight::REGULAR => NSFont::WEIGHT_REGULAR,
                FontWeight::MEDIUM => NSFont::WEIGHT_MEDIUM,
                FontWeight::SEMIBOLD => NSFont::WEIGHT_SEMIBOLD,
                FontWeight::BOLD => NSFont::WEIGHT_BOLD,
            };
            $font = NSFont::systemFontOfSizeWeight($style->font->size, $weight);
            if ($primitive instanceof AppkitButton) {
                $primitive->fontStyled($font);
            } elseif (method_exists($view, 'setFont')) {
                $view->setFont($font);
            }
        }

        if ($style->color !== $before->color && !is_null($style->color)) {
            $nsColor = $this->nsColor($style->color);
            if ($view instanceof NSTextField) {
                $view->setTextColor($nsColor);
            } elseif ($primitive instanceof AppkitButton) {
                $primitive->colorStyled($nsColor);
            } elseif ($view instanceof NSButton) {
                // A button tints its title and a template image with one color.
                $view->setContentTintColor($nsColor);
            }
        }

        if ($style->textAlign !== $before->textAlign && !is_null($style->textAlign) && method_exists($view, 'setAlignment')) {
            $view->setAlignment(match ($style->textAlign) {
                TextAlign::LEFT => NSTextAlignment::LEFT,
                TextAlign::CENTER => NSTextAlignment::CENTER,
                TextAlign::RIGHT => NSTextAlignment::RIGHT,
            });
        }

        if ($style->wrap !== $before->wrap && !is_null($style->wrap) && $view instanceof NSTextField) {
            $truncated = $primitive instanceof TKLabel && $primitive->truncated();

            if (!$truncated) {
                $view->setLineBreakMode($style->wrap ? NSLineBreakMode::WORD_WRAPPING : NSLineBreakMode::CLIPPING);
                $view->setMaximumNumberOfLines($style->wrap ? 0 : 1);
                // A wrapped label takes the width its layout gives it and grows down: its text's own
                // width must not hold the layout wider.
                $view->setContentCompressionResistancePriorityForOrientation(
                    $style->wrap ? 250.0 : 750.0,
                    NSLayoutConstraintOrientation::HORIZONTAL,
                );
            }
        }

        if ($style->tooltip !== $before->tooltip) {
            if ($primitive instanceof AppkitCanvas) {
                $primitive->tooltipStyled();
            } else {
                $view->setToolTip($style->tooltip);
            }
        }

        if ($style->cursor !== $before->cursor) {
            if ($primitive instanceof AppkitCanvas) {
                $primitive->cursorStyled();
            } elseif (is_null($style->cursor) || $style->cursor === Cursor::DEFAULT) {
                unset($this->cursorViews[$uuid]);
            } else {
                $this->cursorViews[$uuid] = ['view' => $view, 'cursor' => $style->cursor];
            }
        }
    }

    /**
     * Starts a view's transition.
     *
     * Fade and move-right are Core Animation animations added to the view's layer, each with its
     * own starting and ending value, so they need nothing drawn to start from: a view that was
     * hidden, or only just built, animates as one on screen does. Fade animates the opacity.
     * Move-right animates it as well, and moves the layer by the view's width: in from the right
     * as it appears, out to the right as it goes. The move is on the layer alone, so the layout
     * that placed the view has nothing to put back. An animation that takes a view away holds its
     * last frame until the view is hidden.
     *
     * Slide-down animates the view's height, and what lies under it moves with it: a constraint
     * holds the starting height, the window's layout is settled on it, and the height it ends at
     * is laid out inside an animation group, which is how Auto Layout animates a change of
     * constraints. A view that slides open is animated a frame after its starting height is laid
     * out, since that animation does start from what was last drawn.
     */
    public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void
    {
        $view = $primitive->native();
        if (!$view instanceof NSView) {
            return;
        }

        $uuid = $primitive->uuid();
        $this->dropTransition($uuid);
        $view->setWantsLayer(true);
        $view->setAlphaValue(1.0);

        if ($transition->kind !== TKTransition::SLIDE_DOWN) {
            $layer = $view->layer();
            if (is_null($layer)) {
                return;
            }

            $moving = $transition->kind === TKTransition::MOVE_RIGHT;
            $pace = match (true) {
                !$moving => kCAMediaTimingFunctionEaseInEaseOut,
                $appearing => kCAMediaTimingFunctionEaseOut,
                default => kCAMediaTimingFunctionEaseIn,
            };
            $across = max(1.0, $view->bounds()->width, (float) $view->superview()?->bounds()->width);

            $this->animate($layer, 'topside.fade', 'opacity', $appearing ? 0.0 : 1.0, $appearing ? 1.0 : 0.0, $transition->seconds, $pace, !$appearing);
            if ($moving) {
                $this->animate($layer, 'topside.move', 'transform.translation.x', $appearing ? $across : 0.0, $appearing ? 0.0 : $across, $transition->seconds, $pace, !$appearing);
            }
            $this->transitionLayers[$uuid] = $layer;

            return;
        }

        $full = max(1.0, $appearing ? $view->fittingSize()->height : $view->bounds()->height);
        $held = $view->heightAnchor()->constraintEqualToConstant($appearing ? 0.0 : $full);
        $held->setActive(true);
        $this->transitionConstraints[$uuid] = $held;
        $settled = $view->window()?->contentView() ?? $view->superview();
        $settled?->layoutSubtreeIfNeeded();

        $lead = $appearing ? min(1.0 / 30.0, $transition->seconds / 2.0) : 0.0;
        $slide = static function () use ($held, $settled, $full, $appearing, $transition, $lead): void {
            NSAnimationContext::beginGrouping();
            $ctx = NSAnimationContext::currentContext();
            $ctx->setDuration(max(0.0, $transition->seconds - $lead));
            $ctx->setAllowsImplicitAnimation(true);
            $held->setConstant($appearing ? $full : 0.0);
            $settled?->layoutSubtreeIfNeeded();
            NSAnimationContext::endGrouping();
        };

        if ($lead <= 0.0) {
            $slide();

            return;
        }

        $target = new ObjCTarget(function () use ($uuid, $slide): void {
            unset($this->transitionStarts[$uuid]);
            $slide();
        });
        $timer = NSTimer::scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats($lead, $target, ObjCTarget::ACTION, null, false);
        $this->transitionStarts[$uuid] = [$timer, $target];
    }

    /**
     * The transition has run its time: its animations are taken off the layer, the height it was
     * held at is let go, and the view is as its layout and its own opacity have it.
     */
    public function endTransition(TKPrimitive $primitive, bool $appeared): void
    {
        $this->dropTransition($primitive->uuid());
    }

    /**
     * One property of a layer, animated between two numbers. $held keeps the last frame on screen
     * once the animation has run, for a view that is hidden next.
     */
    private function animate(CALayer $layer, string $key, string $path, float $from, float $to, float $seconds, string $pace, bool $held): void
    {
        $animation = CABasicAnimation::animationWithKeyPath($path);
        $animation->setFromValue(NSNumber::numberWithDouble($from));
        $animation->setToValue(NSNumber::numberWithDouble($to));
        $animation->setDuration($seconds);
        $animation->setTimingFunction(CAMediaTimingFunction::functionWithName($pace));
        if ($held) {
            $animation->setFillMode(kCAFillModeForwards);
            $animation->setRemovedOnCompletion(false);
        }

        $layer->addAnimationForKey($animation, $key);
    }

    /**
     * A transition is called off or has ended: a start still waiting for its frame is cancelled,
     * the layer's animations are removed, and the height the view was held at is let go.
     */
    private function dropTransition(string $uuid): void
    {
        if (isset($this->transitionStarts[$uuid])) {
            $this->transitionStarts[$uuid][0]->invalidate();
            unset($this->transitionStarts[$uuid]);
        }

        if (isset($this->transitionLayers[$uuid])) {
            $this->transitionLayers[$uuid]->removeAnimationForKey('topside.fade');
            $this->transitionLayers[$uuid]->removeAnimationForKey('topside.move');
            unset($this->transitionLayers[$uuid]);
        }

        if (isset($this->transitionConstraints[$uuid])) {
            $this->transitionConstraints[$uuid]->setActive(false);
            unset($this->transitionConstraints[$uuid]);
        }
    }

    public function watchClicks(TKPrimitiveGroup $group, bool $watching): void
    {
        $view = $group->native();
        if (!$view instanceof NSView) {
            return;
        }

        $uuid = $group->uuid();
        if (!$watching) {
            if (isset($this->clickWatchers[$uuid])) {
                $view->removeGestureRecognizer($this->clickWatchers[$uuid]['recognizer']);
                unset($this->clickWatchers[$uuid]);
            }

            return;
        }

        if (isset($this->clickWatchers[$uuid])) {
            return;
        }

        $target = new ObjCTarget(static function () use ($group): void {
            $group->containerClicked();
        });
        $recognizer = NSClickGestureRecognizer::initWithTargetAction($target, ObjCTarget::ACTION);
        $view->addGestureRecognizer($recognizer);
        $this->clickWatchers[$uuid] = ['recognizer' => $recognizer, 'target' => $target];
    }

    /**
     * AppKit reports a drag to the window, so the window's FileDrops keeps which primitives accept files. A
     * dialog has none, and takes no drops.
     */
    public function watchFileDrops(TKPrimitive $primitive, bool $watching): void
    {
        if (isset($this->dialogs[self::rootOf($primitive)->uuid()])) {
            $bridge = $primitive->kit()->bridge();

            if ($watching && $bridge instanceof ToolkitLibraryConnectionBridge) {
                $bridge->logFailureOnce('AppKit takes no files dropped on a dialog.');
            }

            return;
        }

        $window = $primitive->kit()->window();
        $view = $primitive->native();
        $drops = ($window instanceof AppkitWindow) ? $window->fileDrops() : null;

        if (is_null($drops) || !$view instanceof NSView || !$primitive instanceof BasePrimitive) {
            return;
        }

        $watching ? $drops->accept($primitive, $view) : $drops->forget($primitive);
    }

    public function openLink(string $url): bool
    {
        $nsUrl = NSURL::URLWithString($url);
        if (is_null($nsUrl)) {
            return false;
        }

        return NSWorkspace::sharedWorkspace()->openURL($nsUrl);
    }

    public function clipboard(): AppkitClipboard
    {
        return $this->clipboard ??= new AppkitClipboard($this->pasteboard ?? NSPasteboard::generalPasteboard());
    }

    public function trash(): AppkitTrash
    {
        return $this->trash ??= new AppkitTrash();
    }

    public function datePattern(string $fields): ?string
    {
        return NSDateFormatter::dateFormatFromTemplateOptionsLocale($fields, 0, NSLocale::currentLocale());
    }

    public function showSaveDialog(MixedFunctionWindow $window, SaveRequest $request, Closure $answered): void
    {
        $nativeWindow = $this->sheetHost($window);
        if (is_null($nativeWindow)) {
            $answered(null);

            return;
        }

        $panel = NSSavePanel::savePanel();
        if ($request->name !== '') {
            $panel->setNameFieldStringValue($request->name);
        }
        if (!is_null($request->title)) {
            $panel->setMessage($request->title);
        }
        if (!is_null($request->folder)) {
            $dirUrl = NSURL::fileURLWithPath($request->folder);
            if (!is_null($dirUrl)) {
                $panel->setDirectoryURL($dirUrl);
            }
        }

        $panel->beginSheetModalForWindowCompletionHandler($nativeWindow, function (int $result) use ($panel, $nativeWindow, $answered): void {
            $this->endSheetOver($nativeWindow, $panel, static fn () => $panel->orderOut(null));

            if ($result === NSModalResponseOK) {
                $answered($panel->URL()?->path());
            } else {
                $answered(null);
            }
        });
    }

    /**
     * An NSOpenPanel asks for files, folders or either, one or several.
     */
    public function canOpen(OpenRequest $request): bool
    {
        return true;
    }

    /**
     * An open panel as a sheet on the window, answered with the path of each of its URLs. The kinds of file
     * that can be picked are the request's extensions that the system knows a type for; with none, any file
     * can be. A folder can be picked whatever they are.
     */
    public function showOpenDialog(MixedFunctionWindow $window, OpenRequest $request, Closure $answered): void
    {
        $nativeWindow = $this->sheetHost($window);
        if (is_null($nativeWindow)) {
            $answered(null);

            return;
        }

        $panel = NSOpenPanel::openPanel();
        $panel->setCanChooseFiles($request->choose !== OpenKind::FOLDERS);
        $panel->setCanChooseDirectories($request->choose !== OpenKind::FILES);
        $panel->setAllowsMultipleSelection($request->several);
        if (!is_null($request->title)) {
            $panel->setMessage($request->title);
        }
        if (!is_null($request->folder)) {
            $dirUrl = NSURL::fileURLWithPath($request->folder);
            if (!is_null($dirUrl)) {
                $panel->setDirectoryURL($dirUrl);
            }
        }

        $types = [];
        foreach ($request->extensions as $extension) {
            $type = UTType::typeWithFilenameExtension($extension);
            if (!is_null($type)) {
                $types[] = $type;
            }
        }
        if ($types !== [] && $request->choose !== OpenKind::FOLDERS) {
            $panel->setAllowedContentTypes($types);
        }

        $panel->beginSheetModalForWindowCompletionHandler($nativeWindow, function (int $result) use ($panel, $nativeWindow, $answered): void {
            $this->endSheetOver($nativeWindow, $panel, static fn () => $panel->orderOut(null));
            $answered($result === NSModalResponseOK
                ? array_map(static fn (NSURL $url): string => (string) $url->path(), $panel->URLs())
                : null);
        });
    }

    public function showAlertDialog(MixedFunctionWindow $window, Alert $alert, Closure $answered): void
    {
        $nativeWindow = $this->sheetHost($window);
        if (is_null($nativeWindow)) {
            $answered($alert->cancel >= 0 ? $alert->cancel : $alert->default);

            return;
        }

        $nsAlert = NSAlert::init();
        $nsAlert->setMessageText($alert->message);
        $nsAlert->setInformativeText($alert->detail);
        $nsAlert->setAlertStyle(match ($alert->style) {
            AlertStyle::INFORMATION => NSAlertStyle::INFORMATIONAL,
            AlertStyle::WARNING => NSAlertStyle::WARNING,
            AlertStyle::CRITICAL => NSAlertStyle::CRITICAL,
        });

        foreach ($alert->buttons as $place => $label) {
            $nsAlert->addButtonWithTitle($label)->setHasDestructiveAction($place === $alert->destructive);
        }

        // The alert's sheet is still up as the handler is called, so it is ordered out here, and the keyboard
        // is back before anyone is answered.
        $nsAlert->beginSheetModalForWindowCompletionHandler($nativeWindow, function (int $code) use ($nsAlert, $nativeWindow, $answered): void {
            $sheet = $nsAlert->window();
            $this->endSheetOver($nativeWindow, $sheet, static fn () => $sheet->orderOut(null));
            $answered(max(0, $code - NSAlertFirstButtonReturn));
        });
    }

    /**
     * Pops the menu up on the window's next pass of events. The call that does so returns once the menu has
     * closed, and what was chosen is answered after it, with the thread the application's again.
     */
    public function showContextMenu(TKPrimitive $on, Menu $menu, float $x, float $y, Closure $answered): bool
    {
        $window = $on->kit()->window();
        $view = $on->native();

        if (!$window instanceof AppkitWindow || !$view instanceof NSView) {
            return false;
        }

        $this->contextMenu = $opening = new AppkitContextMenu($menu, $view, $x, $y);
        $window->hold(
            static function () use ($opening, $on): void {
                $bridge = $on->kit()->bridge();

                if (!$opening->open() && $bridge instanceof ToolkitLibraryConnectionBridge) {
                    $bridge->logFailure("AppKit opened no context menu on [{$on->path()}]: its view is in no window.");
                }
            },
            function () use ($opening, $answered): void {
                if ($this->contextMenu === $opening) {
                    $this->contextMenu = null;
                }

                $answered(...($opening->chosen() ?? [null]));
            },
        );

        return true;
    }

    public function closeContextMenu(): void
    {
        $this->contextMenu?->cancel();
        $this->contextMenu = null;
    }

    /** The menu that is open, or that the next pass of events opens. */
    public function contextMenu(): ?AppkitContextMenu
    {
        return $this->contextMenu;
    }

    public function showAboutPanel(MixedFunctionWindow $window, string $name, string $version): void
    {
        NSApplication::sharedApplication()->orderFrontStandardAboutPanelWithOptions([
            'ApplicationName' => $name,
            'ApplicationVersion' => $version,
        ]);
    }

    private function applySizeConstraints(string $uuid, NSView $view, Style $style): void
    {
        if (isset($this->sizeConstraints[$uuid])) {
            NSLayoutConstraint::deactivateConstraints($this->sizeConstraints[$uuid]);
            unset($this->sizeConstraints[$uuid]);
        }

        $constraints = [];
        if (!is_null($style->minSize)) {
            if ($style->minSize->width > 0) {
                $constraints[] = $view->widthAnchor()->constraintGreaterThanOrEqualToConstant((float) $style->minSize->width);
            }
            if ($style->minSize->height > 0) {
                $constraints[] = $view->heightAnchor()->constraintGreaterThanOrEqualToConstant((float) $style->minSize->height);
            }
        }
        if (!is_null($style->maxSize)) {
            if ($style->maxSize->width > 0) {
                $constraints[] = $view->widthAnchor()->constraintLessThanOrEqualToConstant((float) $style->maxSize->width);
            }
            if ($style->maxSize->height > 0) {
                $constraints[] = $view->heightAnchor()->constraintLessThanOrEqualToConstant((float) $style->maxSize->height);
            }
        }

        // A view's shape is one more constraint, height = width / ratio, so Auto Layout sizes the
        // view in the same pass that lays the window out: while the window is dragged the height
        // follows the width with nothing to wait for. Its priority is 490, AppKit's
        // NSLayoutPriorityDragThatCannotResizeWindow: under a drag of the window's edge (510), so a
        // shape never stops the window from being made narrower, and under the least and most
        // sizes, which are required and win where they disagree with it.
        if (!is_null($style->aspectRatio) && $style->aspectRatio > 0.0) {
            $shape = $view->heightAnchor()->constraintEqualToAnchorMultiplier($view->widthAnchor(), 1.0 / $style->aspectRatio);
            $shape->setPriority(490.0);
            $constraints[] = $shape;
        }

        if ($constraints !== []) {
            $view->setTranslatesAutoresizingMaskIntoConstraints(false);
            NSLayoutConstraint::activateConstraints($constraints);
            $this->sizeConstraints[$uuid] = $constraints;
        }
    }

    /**
     * Places a view in its parent. An overlay, a column, a row and a scroll view place their own children, each by
     * the child's fill, align and margin. A view that fills is also let go of its own size, so its
     * column or row can give it the spare room along the axis.
     */
    private function applyPlacement(TKPrimitive $primitive, NSView $view, Style $style): void
    {
        $parent = $primitive->parent();

        if (!is_null($style->fill)) {
            $hPrio = ($style->fill === Fill::BOTH || $style->fill === Fill::HORIZONTAL) ? 1.0 : 250.0;
            $vPrio = ($style->fill === Fill::BOTH || $style->fill === Fill::VERTICAL) ? 1.0 : 250.0;
            $view->setContentHuggingPriorityForOrientation($hPrio, NSLayoutConstraintOrientation::HORIZONTAL);
            $view->setContentHuggingPriorityForOrientation($vPrio, NSLayoutConstraintOrientation::VERTICAL);

            // A stack view hugs its arranged views with a priority of its own, apart from the one every
            // view has, so a column or row that fills has to let go with that one too.
            if ($view instanceof NSStackView) {
                $view->setHuggingPriorityForOrientation($hPrio, NSLayoutConstraintOrientation::HORIZONTAL);
                $view->setHuggingPriorityForOrientation($vPrio, NSLayoutConstraintOrientation::VERTICAL);
            }
        }

        if ($parent instanceof AppkitOverlay || $parent instanceof AppkitColumn || $parent instanceof AppkitRow || $parent instanceof AppkitScrollView) {
            $parent->placeChild($primitive);
        }
    }

    private function applyLayerStyle(TKPrimitive $primitive, NSView $view, Style $style): void
    {
        $view->setWantsLayer(true);
        $layer = $view->layer();
        if (is_null($layer)) {
            return;
        }

        if (!is_null($style->background)) {
            $layer->setBackgroundColor($this->nsColor($style->background)->CGColor());
        } else {
            $layer->setBackgroundColor(null);
        }

        if (!is_null($style->cornerRadius)) {
            $cr = $style->cornerRadius;
            $nonZero = array_values(array_unique(array_filter(
                [$cr->topLeft, $cr->topRight, $cr->bottomRight, $cr->bottomLeft],
                static fn(int $v): bool => $v > 0,
            )));

            if (count($nonZero) > 1) {
                $bridge = $primitive->kit()->bridge();
                if ($bridge instanceof ToolkitLibraryConnectionBridge) {
                    $bridge->logFailure("AppKit CALayer refused heterogeneous cornerRadius on [{$primitive->path()}].");
                }
            } elseif (count($nonZero) === 1) {
                $radius = $nonZero[0];
                $mask = 0;
                if ($cr->topLeft > 0) { $mask |= CACornerMask::MIN_X_MAX_Y_CORNER->value; }
                if ($cr->topRight > 0) { $mask |= CACornerMask::MAX_X_MAX_Y_CORNER->value; }
                if ($cr->bottomRight > 0) { $mask |= CACornerMask::MAX_X_MIN_Y_CORNER->value; }
                if ($cr->bottomLeft > 0) { $mask |= CACornerMask::MIN_X_MIN_Y_CORNER->value; }
                $layer->setCornerRadius((float) $radius);
                $layer->setMaskedCorners($mask);
            } else {
                $layer->setCornerRadius(0.0);
            }
        }

        if (!is_null($style->border)) {
            $layer->setBorderWidth((float) $style->border->width);
            $layer->setBorderColor($this->nsColor($style->border->color)->CGColor());
        } else {
            $layer->setBorderWidth(0.0);
            $layer->setBorderColor(null);
        }

        if (!is_null($style->clip)) {
            $layer->setMasksToBounds($style->clip);
        }
    }

    private function installCursorMonitor(string $name, NSWindow $nativeWindow): void
    {
        if (isset($this->cursorMonitors[$name])) {
            return;
        }

        $nativeWindow->setAcceptsMouseMovedEvents(true);
        $monitor = NSEvent::addLocalMonitorForEventsMatchingMaskHandler(
            NSEventMask::MOUSE_MOVED,
            function (NSEvent $event) use ($nativeWindow): NSEvent {
                $content = $nativeWindow->contentView();

                // The monitor sees the moves over every window of the application.
                if (!is_null($content) && ($event->windowNumber() === $nativeWindow->windowNumber())) {
                    $this->showCursor($this->cursorOver($content, $event->locationInWindow()));
                }

                return $event;
            },
        );
        $this->cursorMonitors[$name] = $monitor;
    }

    /**
     * The cursor styles ask for at a point of a window: the nearest styled view's, from the one under the
     * point up. DEFAULT where none is styled, and over a canvas with a cursor of its own.
     *
     * @param NSPoint $inWindow in the window's base coordinates
     */
    public function cursorOver(NSView $content, NSPoint $inWindow): Cursor
    {
        $hit = ($this->cursorViews === []) ? null : $content->hitTest($inWindow);

        while ($hit instanceof NSView) {
            $found = array_find($this->cursorViews, static fn (array $entry): bool => $entry['view'] === $hit);

            if (!is_null($found)) {
                return $found['cursor'];
            }

            $hit = $hit->superview();
        }

        return Cursor::DEFAULT;
    }

    /**
     * Says that a canvas has a cursor of its own, which AppKit shows from its cursor rectangles, or with
     * null that it no longer has. No style's cursor is shown over it meanwhile, its ancestors' among them.
     */
    public function leaveCursorTo(string $uuid, ?NSView $view): void
    {
        if (is_null($view)) {
            unset($this->cursorViews[$uuid]);
        } else {
            $this->cursorViews[$uuid] = ['view' => $view, 'cursor' => Cursor::DEFAULT];
        }
    }

    public function nativeCursor(Cursor $cursor): NSCursor
    {
        return match ($cursor) {
            Cursor::DEFAULT => NSCursor::arrowCursor(),
            Cursor::POINTER => NSCursor::pointingHandCursor(),
            Cursor::TEXT => NSCursor::IBeamCursor(),
            Cursor::RESIZE_HORIZONTAL => NSCursor::resizeLeftRightCursor(),
            Cursor::RESIZE_VERTICAL => NSCursor::resizeUpDownCursor(),
            Cursor::NOT_ALLOWED => NSCursor::operationNotAllowedCursor(),
        };
    }

    /**
     * Shows a style's cursor, and the arrow once as the pointer goes off the styled view. From then on the
     * cursor is AppKit's: a text field's or a canvas's own rectangles set it as this move reaches them.
     */
    private function showCursor(Cursor $cursor): void
    {
        if (($cursor !== Cursor::DEFAULT) || ($this->cursorShown !== Cursor::DEFAULT)) {
            $this->nativeCursor($cursor)->set();
        }

        $this->cursorShown = $cursor;
    }

    private function removeCursorMonitor(string $windowName): void
    {
        if (isset($this->cursorMonitors[$windowName])) {
            NSEvent::removeMonitor($this->cursorMonitors[$windowName]);
            unset($this->cursorMonitors[$windowName]);
        }
    }

    private function nsColor(Color $color): NSColor
    {
        return NSColor::colorWithRedGreenBlueAlpha(
            $color->r / 255.0,
            $color->g / 255.0,
            $color->b / 255.0,
            $color->a / 255.0,
        );
    }
}
