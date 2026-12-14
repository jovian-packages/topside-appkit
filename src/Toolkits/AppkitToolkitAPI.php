<?php

namespace Jovian\UIToolkits\Appkit\Toolkits;

use Closure;
use NSAlert;
use NSAlertStyle;
use NSAnimationContext;
use NSApplication;
use NSButton;
use NSClickGestureRecognizer;
use NSColor;
use NSCursor;
use NSEdgeInsets;
use NSEvent;
use NSEventMask;
use NSFont;
use NSLayoutConstraint;
use NSLayoutConstraintOrientation;
use NSLineBreakMode;
use NSObject;
use NSRect;
use NSSavePanel;
use NSStackView;
use NSTextAlignment;
use NSTextField;
use NSURL;
use NSView;
use NSWindow;
use NSWorkspace;
use ObjCTarget;
use CACornerMask;
use Surface\NutsAndBolts\Color;
use Surface\Toolkits\ToolkitAPI;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\AlertStyle;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\UI\Align;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\FontWeight;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKOverlay;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\TKRow;
use Surface\Contracts\Toolkits\UI\TKTransition;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\MixedFunctionWindow;

class AppkitToolkitAPI extends ToolkitAPI
{
    /** @var array<string, list<NSLayoutConstraint>> */
    protected array $sizeConstraints = [];

    /** @var array<string, list<NSLayoutConstraint>> */
    protected array $overlayConstraints = [];

    /** @var array<string, NSLayoutConstraint> */
    protected array $stretchConstraints = [];

    /** @var array<string, array{recognizer: NSClickGestureRecognizer, target: ObjCTarget}> */
    protected array $clickWatchers = [];

    /** @var array<string, array{view: NSView, cursor: Cursor}> */
    protected array $cursorViews = [];

    /** @var array<string, NSObject> */
    protected array $cursorMonitors = [];

    /** @var array<string, NSLayoutConstraint> */
    protected array $transitionConstraints = [];

    public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $nativeWindow = $window->nativeWindow();
        $nativeView = $content->native();

        if ($nativeWindow instanceof NSWindow && $nativeView instanceof NSView) {
            $nativeWindow->setContentView($nativeView);
            $this->installCursorMonitor($window, $nativeWindow);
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

    public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void
    {
        $view = $primitive->native();
        if (!$view instanceof NSView) {
            return;
        }

        $uuid = $primitive->uuid();

        if ($style->minSize !== $before->minSize || $style->maxSize !== $before->maxSize) {
            $this->applySizeConstraints($uuid, $view, $style);
        }

        if ($style->fill !== $before->fill || $style->align !== $before->align || $style->margin !== $before->margin) {
            $this->applyPlacement($primitive, $view, $style);
        }

        if ($style->padding !== $before->padding && $view instanceof NSStackView && !is_null($style->padding)) {
            $p = $style->padding;
            $view->setEdgeInsets(new NSEdgeInsets((float) $p->top, (float) $p->left, (float) $p->bottom, (float) $p->right));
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
            if (method_exists($view, 'setFont')) {
                $view->setFont($font);
            }
        }

        if ($style->color !== $before->color && !is_null($style->color)) {
            $nsColor = $this->nsColor($style->color);
            if ($view instanceof NSTextField) {
                $view->setTextColor($nsColor);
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
            $view->setLineBreakMode($style->wrap ? NSLineBreakMode::BY_WORD_WRAPPING : NSLineBreakMode::BY_CLIPPING);
            $view->setMaximumNumberOfLines($style->wrap ? 0 : 1);
        }

        if ($style->tooltip !== $before->tooltip) {
            $view->setToolTip($style->tooltip);
        }

        if ($style->cursor !== $before->cursor) {
            if (is_null($style->cursor) || $style->cursor === Cursor::DEFAULT) {
                unset($this->cursorViews[$uuid]);
            } else {
                $this->cursorViews[$uuid] = ['view' => $view, 'cursor' => $style->cursor];
            }
        }
    }

    public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void
    {
        $view = $primitive->native();
        if (!$view instanceof NSView) {
            return;
        }

        $view->setWantsLayer(true);
        NSAnimationContext::beginGrouping();
        $ctx = NSAnimationContext::currentContext();
        $ctx->setDuration($transition->seconds);
        $ctx->setAllowsImplicitAnimation(true);

        if ($transition->kind === TKTransition::FADE) {
            if ($appearing) {
                $view->setAlphaValue(0.0);
                $view->animator()->setAlphaValue(1.0);
            } else {
                $view->animator()->setAlphaValue(0.0);
            }
        } elseif ($transition->kind === TKTransition::SLIDE_DOWN) {
            $uuid = $primitive->uuid();
            if (isset($this->transitionConstraints[$uuid])) {
                $this->transitionConstraints[$uuid]->setActive(false);
            }
            $target = $appearing ? max(1.0, $view->fittingSize()->height) : 0.0;
            $c = $view->heightAnchor()->constraintEqualToConstant($appearing ? 0.0 : max(1.0, $view->bounds()->height));
            $c->setActive(true);
            $this->transitionConstraints[$uuid] = $c;
            $c->setConstant($target);
            $view->superview()?->layoutSubtreeIfNeeded();
        } elseif ($transition->kind === TKTransition::MOVE_RIGHT) {
            $view->animator()->setAlphaValue($appearing ? 1.0 : 0.0);
        }

        NSAnimationContext::endGrouping();
    }

    public function endTransition(TKPrimitive $primitive, bool $appeared): void
    {
        $uuid = $primitive->uuid();
        if (isset($this->transitionConstraints[$uuid])) {
            $this->transitionConstraints[$uuid]->setActive(false);
            unset($this->transitionConstraints[$uuid]);
        }

        $view = $primitive->native();
        if ($view instanceof NSView && $appeared) {
            $view->setAlphaValue(1.0);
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

    public function openLink(string $url): bool
    {
        $nsUrl = NSURL::URLWithString($url);
        if (is_null($nsUrl)) {
            return false;
        }

        return NSWorkspace::sharedWorkspace()->openURL($nsUrl);
    }

    public function showSaveDialog(MixedFunctionWindow $window, SaveRequest $request, Closure $answered): void
    {
        $nativeWindow = $window->nativeWindow();
        if (!$nativeWindow instanceof NSWindow) {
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

        $panel->beginSheetModalForWindowCompletionHandler($nativeWindow, static function (int $result) use ($panel, $answered): void {
            if ($result === NSModalResponseOK) {
                $answered($panel->URL()?->path());
            } else {
                $answered(null);
            }
        });
    }

    public function showAlertDialog(MixedFunctionWindow $window, Alert $alert, Closure $answered): void
    {
        $nativeWindow = $window->nativeWindow();
        if (!$nativeWindow instanceof NSWindow) {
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

        foreach ($alert->buttons as $label) {
            $nsAlert->addButtonWithTitle($label);
        }

        $nsAlert->beginSheetModalForWindowCompletionHandler($nativeWindow, static function (int $code) use ($answered): void {
            $answered(max(0, $code - NSAlertFirstButtonReturn));
        });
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

        if ($constraints !== []) {
            $view->setTranslatesAutoresizingMaskIntoConstraints(false);
            NSLayoutConstraint::activateConstraints($constraints);
            $this->sizeConstraints[$uuid] = $constraints;
        }
    }

    private function applyPlacement(TKPrimitive $primitive, NSView $view, Style $style): void
    {
        $parent = $primitive->parent();
        $uuid = $primitive->uuid();

        if ($parent instanceof TKOverlay && $parent->native() instanceof NSView) {
            if (isset($this->overlayConstraints[$uuid])) {
                NSLayoutConstraint::deactivateConstraints($this->overlayConstraints[$uuid]);
                unset($this->overlayConstraints[$uuid]);
            }

            $host = $parent->native();
            $view->setTranslatesAutoresizingMaskIntoConstraints(false);
            $m = $style->margin;
            $top = (float) ($m?->top ?? 0);
            $right = (float) ($m?->right ?? 0);
            $bottom = (float) ($m?->bottom ?? 0);
            $left = (float) ($m?->left ?? 0);

            $c = [];
            $fillH = $style->fill === Fill::BOTH || $style->fill === Fill::HORIZONTAL;
            $fillV = $style->fill === Fill::BOTH || $style->fill === Fill::VERTICAL;

            if ($fillH) {
                $c[] = $view->leadingAnchor()->constraintEqualToAnchorConstant($host->leadingAnchor(), $left);
                $c[] = $view->trailingAnchor()->constraintEqualToAnchorConstant($host->trailingAnchor(), -$right);
            } else {
                $h = $style->align?->horizontal ?? Align::START;
                $c[] = match ($h) {
                    Align::CENTER => $view->centerXAnchor()->constraintEqualToAnchor($host->centerXAnchor()),
                    Align::END => $view->trailingAnchor()->constraintEqualToAnchorConstant($host->trailingAnchor(), -$right),
                    default => $view->leadingAnchor()->constraintEqualToAnchorConstant($host->leadingAnchor(), $left),
                };
            }

            if ($fillV) {
                $c[] = $view->topAnchor()->constraintEqualToAnchorConstant($host->topAnchor(), $top);
                $c[] = $view->bottomAnchor()->constraintEqualToAnchorConstant($host->bottomAnchor(), -$bottom);
            } else {
                $v = $style->align?->vertical ?? Align::START;
                $c[] = match ($v) {
                    Align::CENTER => $view->centerYAnchor()->constraintEqualToAnchor($host->centerYAnchor()),
                    Align::END => $view->bottomAnchor()->constraintEqualToAnchorConstant($host->bottomAnchor(), -$bottom),
                    default => $view->topAnchor()->constraintEqualToAnchorConstant($host->topAnchor(), $top),
                };
            }

            NSLayoutConstraint::activateConstraints($c);
            $this->overlayConstraints[$uuid] = $c;

            return;
        }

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

        $this->applyStretch($primitive, $view, $style);
    }

    /**
     * Stretches a child that fills across its column or row. A stack view sizes a child along its axis
     * by the child's hugging priority, but across it leaves the child at its own size, and a view with
     * no size of its own, a canvas or a spacer, takes whatever its siblings leave it.
     *
     * So the child is asked to be longer than any window, at a priority of 200: above the hugging of 1
     * that filling gives it, below the 250 a container that does not fill hugs its content with, so
     * that container is not widened, and below the 500 a window holds its size with.
     */
    private function applyStretch(TKPrimitive $primitive, NSView $view, Style $style): void
    {
        $uuid = $primitive->uuid();

        if (isset($this->stretchConstraints[$uuid])) {
            $this->stretchConstraints[$uuid]->setActive(false);
            unset($this->stretchConstraints[$uuid]);
        }

        $parent = $primitive->parent();
        $stretch = null;

        if (($parent instanceof TKColumn) && (($style->fill === Fill::BOTH) || ($style->fill === Fill::HORIZONTAL))) {
            $stretch = $view->widthAnchor()->constraintEqualToConstant(100000.0);
        } elseif (($parent instanceof TKRow) && (($style->fill === Fill::BOTH) || ($style->fill === Fill::VERTICAL))) {
            $stretch = $view->heightAnchor()->constraintEqualToConstant(100000.0);
        }

        if ($stretch) {
            $stretch->setPriority(200.0);
            $stretch->setActive(true);
            $this->stretchConstraints[$uuid] = $stretch;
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

    private function installCursorMonitor(MixedFunctionWindow $window, NSWindow $nativeWindow): void
    {
        $name = $window->name();
        if (isset($this->cursorMonitors[$name])) {
            return;
        }

        $nativeWindow->setAcceptsMouseMovedEvents(true);
        $monitor = NSEvent::addLocalMonitorForEventsMatchingMaskHandler(
            NSEventMask::MOUSE_MOVED,
            function (NSEvent $event) use ($nativeWindow): NSEvent {
                if ($this->cursorViews === []) {
                    return $event;
                }
                $content = $nativeWindow->contentView();
                if (is_null($content)) {
                    return $event;
                }
                $hit = $content->hitTest($event->locationInWindow());
                $wanted = Cursor::DEFAULT;
                while ($hit instanceof NSView) {
                    foreach ($this->cursorViews as $entry) {
                        if ($entry['view'] === $hit) {
                            $wanted = $entry['cursor'];
                            break 2;
                        }
                    }
                    $hit = $hit->superview();
                }
                if ($wanted === Cursor::POINTER) {
                    NSCursor::pointingHandCursor()->set();
                } else {
                    NSCursor::arrowCursor()->set();
                }

                return $event;
            },
        );
        $this->cursorMonitors[$name] = $monitor;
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
