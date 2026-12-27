<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSButton;
use ObjCTarget;
use NSStackView;
use NSLayoutAttribute;
use NSControlStateValue;
use NSUserInterfaceLayoutOrientation;
use Surface\Toolkits\UI\TKRadioGroup;

/**
 * Radio buttons in a stack view of their own. AppKit has those with one superview and one action clear each
 * other, so the stack view is what makes them a group, and keeps two groups in one column apart.
 */
class AppkitRadioGroup extends TKRadioGroup
{
    protected NSStackView $view;

    /** @var list<NSButton> */
    protected array $buttons = [];

    /** @var list<ObjCTarget> */
    protected array $targets = [];

    public function native(): NSStackView
    {
        return $this->view;
    }

    /**
     * @return list<NSButton> each option's button, in order
     */
    public function buttons(): array
    {
        return $this->buttons;
    }

    protected function bootstrapNative(): void
    {
        $this->view = NSStackView::stackViewWithViews([]);
        $this->view->setOrientation($this->horizontal
            ? NSUserInterfaceLayoutOrientation::HORIZONTAL
            : NSUserInterfaceLayoutOrientation::VERTICAL);
        $this->view->setAlignment($this->horizontal ? NSLayoutAttribute::CENTER_Y : NSLayoutAttribute::LEADING);
        $this->view->setSpacing($this->horizontal ? 16.0 : 6.0);
        $this->applyOptions($this->options);
        $this->applySelected($this->selected);
    }

    protected function applyOptions(array $options): void
    {
        $this->clear();

        foreach ($options as $index => $label) {
            $target = new ObjCTarget(fn () => $this->chosen($index));
            $button = NSButton::radioButtonWithTitleTargetAction($label, $target, ObjCTarget::ACTION);
            $this->view->addArrangedSubview($button);
            $this->targets[] = $target;
            $this->buttons[] = $button;
        }
    }

    protected function applySelected(int $index): void
    {
        foreach ($this->buttons as $at => $button) {
            $button->setState($at === $index ? NSControlStateValue::ON : NSControlStateValue::OFF);
        }
    }

    protected function applyDisabledOptions(array $indexes): void
    {
        foreach ($this->buttons as $at => $button) {
            $button->setEnabled($this->isEnabled() && !in_array($at, $indexes, true));
        }
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->applyDisabledOptions($this->disabledOptions);
    }

    protected function destroyNative(): void
    {
        $this->clear();
        $this->view->removeFromSuperview();
    }

    private function clear(): void
    {
        foreach ($this->buttons as $button) {
            $button->setTarget(null);
            $this->view->removeArrangedSubview($button);
            $button->removeFromSuperview();
        }

        [$this->buttons, $this->targets] = [[], []];
    }
}
