<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSObject;
use ObjCDelegate;
use ObjCTarget;
use NSStackView;
use NSTextField;
use NSTextView;
use NSWindow;
use NSEventType;
use ObjCObserver;
use NSApplication;
use NSControlSize;
use NSSearchField;
use NSFocusRingType;
use NSSecureTextField;
use NSNotificationCenter;
use Surface\Contracts\Input\Key;
use Surface\Toolkits\UI\TKTextInput;
use Surface\Contracts\Toolkits\UI\Style;

/**
 * A line of text to type into. AppKit hides what is typed with a field of another class, and
 * its search field is a third, so turning `secret` or `search` on or off puts a new field in the
 * old one's place, holding what the old one held and styled as it was. A field that is both
 * hides its text: AppKit has no search field that does.
 */
class AppkitTextInput extends TKTextInput
{
    protected NSTextField $view;

    protected ?ObjCTarget $target = null;

    protected ?ObjCDelegate $commands = null;

    protected ?NSObject $observer = null;

    protected ?ObjCObserver $responder = null;

    protected ?NSWindow $watched = null;

    public function native(): NSTextField { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = $this->field($this->value);
        $this->wire();
    }

    protected function applyValue(string $value): void { $this->view->setStringValue($value); }
    protected function applyPlaceholder(?string $placeholder): void { $this->view->setPlaceholderString($placeholder ?? ''); }

    /**
     * The field that hides its text, or the one that shows it, takes the place of the one on screen.
     */
    protected function applySecret(bool $secret): void { $this->replaceField(); }

    /**
     * AppKit's search field, with its glyph, its rounded shape and its clear button, takes the
     * place of the plain one, or the plain one comes back.
     */
    protected function applySearch(bool $search): void { $this->replaceField(); }

    private function replaceField(): void
    {
        $old = $this->view;
        $fresh = $this->field($old->stringValue());
        $fresh->setHidden($old->isHidden());
        $fresh->setEnabled($this->isEnabled());

        $this->unwire();
        $this->view = $fresh;
        $this->wire();

        $host = $old->superview();
        if ($host instanceof NSStackView) {
            $index = 0;
            foreach ($host->arrangedSubviews() as $i => $arranged) {
                if ($arranged->isEqual($old)) {
                    $index = $i;
                }
            }
            $host->removeArrangedSubview($old);
            $old->removeFromSuperview();
            $host->insertArrangedSubviewAtIndex($fresh, $index);
        } elseif (!is_null($host)) {
            $old->removeFromSuperview();
            $host->addSubview($fresh);
        }

        // The old field's constraints went with it: the parent places the new one, and its style is put on again.
        $parent = $this->parent();
        if ($parent instanceof AppkitColumn || $parent instanceof AppkitRow || $parent instanceof AppkitOverlay || $parent instanceof AppkitScrollView) {
            $parent->placeAgain($this);
        }
        $this->applyBorderless($this->borderless);
        $this->kit->api()->applyStyle($this, $this->style(), Style::empty());
    }

    /**
     * Without its frame the field has no bezel, no background and no focus ring: its text alone,
     * over whatever it sits in. With it, the bezel alone is asked for: AppKit turns a bezel into a
     * plain line when a border is asked for as well. A search field draws its own background.
     */
    protected function applyBorderless(bool $borderless): void
    {
        if ($borderless) {
            $this->view->setBordered(false);
        }
        $this->view->setBezeled(!$borderless);
        if (!$this->view instanceof NSSearchField) {
            $this->view->setDrawsBackground(!$borderless);
        }
        $this->view->setFocusRingType($borderless ? NSFocusRingType::NONE : NSFocusRingType::DEFAULT);
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        $this->unwire();
        $this->view->removeFromSuperview();
    }

    private function field(string $value): NSTextField
    {
        if ($this->search && !$this->secret) {
            // Made by its frame, the search field keeps the rounded shape AppKit gives it; the size
            // is the large one a sidebar or a toolbar shows.
            $field = NSSearchField::initWithFrame(new NSRect(0.0, 0.0, 160.0, 28.0));
            $field->setControlSize(NSControlSize::LARGE);
            // Its action goes on Return or a click on its search button, not as the text is typed.
            $field->setSendsWholeSearchString(true);
            $field->setStringValue($value);
        } else {
            $field = $this->secret ? NSSecureTextField::textFieldWithString($value) : NSTextField::textFieldWithString($value);
        }
        $field->setPlaceholderString($this->placeholder ?? '');
        // Return submits the field; giving up the focus does not.
        $field->cell()->setSendsActionOnEndEditing(false);

        return $field;
    }

    /**
     * Whether the field's action was sent for Return or Enter, and not for a click in a search field.
     */
    private function sentByReturn(): bool
    {
        $event = NSApplication::sharedApplication()->currentEvent();

        return $event?->type() === NSEventType::KEY_DOWN
            && in_array(Key::fromDarwin($event->keyCode()), [Key::ENTER, Key::NUMPAD_ENTER], true);
    }

    /**
     * Return in the field submits it, and every change to its text is posted. AppKit passes Return on to the
     * window's default button only from a field with no action, so this one passes it on itself.
     */
    private function wire(): void
    {
        $this->target = new ObjCTarget(function (): void {
            $this->submitted($this->view->stringValue());

            if ($this->sentByReturn()) {
                $this->kit->api()->pressDefault($this);
            }
        });
        $this->view->setTarget($this->target);
        $this->view->setAction(ObjCTarget::ACTION);

        // The field asks this about each editing command before it does it. Escape is the one named here: it is
        // told, and then left to AppKit, unless it presses a button of the dialog the field is in.
        $this->commands = new ObjCDelegate('NSTextFieldDelegate');
        $this->commands->on('control:textView:doCommandBySelector:', function (NSObject $field, NSObject $editor, string $selector): bool {
            if ($selector !== 'cancelOperation:') {
                return false;
            }

            $this->cancelled();

            return $this->kit->api()->pressDefaultCancel($this);
        });
        $this->view->setDelegate($this->commands);

        $this->observer = NSNotificationCenter::defaultCenter()->addObserverForNameObjectQueueUsingBlock(
            NSControlTextDidChangeNotification,
            $this->view,
            null,
            function (): void {
                $this->changed($this->view->stringValue());
            },
        );

        // The window's first responder is the field as it takes the focus, and next the window's
        // field editor, which is handed over before it is given a delegate: an editor with none
        // yet belongs to whichever field took the focus just before it, so the focus stays as it
        // is. An editor's delegate is its field; anything else has the focus once it is given up.
        $this->watched = $this->kit->api()->windowFor($this);
        $this->responder = new ObjCObserver(function (): void {
            $holder = $this->watched?->firstResponder();
            if ($holder instanceof NSTextView) {
                $holder = $holder->delegate();
                if (is_null($holder)) {
                    return;
                }
            }
            $this->focusChanged(!is_null($holder) && $holder->isEqual($this->view));
        });
        $this->responder->observe($this->watched, 'firstResponder', ObjCObserver::OPTION_NEW, 0);
    }

    private function unwire(): void
    {
        if (!is_null($this->observer)) {
            NSNotificationCenter::defaultCenter()->removeObserver($this->observer);
            $this->observer = null;
        }

        if (!is_null($this->responder) && !is_null($this->watched)) {
            $this->responder->stop($this->watched, 'firstResponder', 0);
        }
        [$this->responder, $this->watched] = [null, null];

        $this->view->setTarget(null);
        $this->view->setDelegate(null);
        [$this->target, $this->commands] = [null, null];
    }
}
