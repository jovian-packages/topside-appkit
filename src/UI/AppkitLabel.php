<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSTextField;
use NSLineBreakMode;
use NSLayoutConstraintOrientation;
use Surface\Toolkits\UI\TKLabel;

class AppkitLabel extends TKLabel
{
    protected NSTextField $view;

    public function native(): NSTextField
    {
        return $this->view;
    }

    protected function bootstrapNative(): void
    {
        $this->view = NSTextField::labelWithString($this->text);
    }

    protected function applyText(string $text): void
    {
        $this->view->setStringValue($text);
    }

    /**
     * A truncated label is one line that ends in an ellipsis where it runs out of room, and gives
     * way to its layout's width instead of holding its text's. Let go of, the label is one clipped
     * line or as many wrapped ones as its style says.
     */
    protected function applyTruncated(bool $truncated): void
    {
        $wraps = !$truncated && ($this->style()->wrap ?? false);

        $this->view->setLineBreakMode(match (true) {
            $truncated => NSLineBreakMode::TRUNCATING_TAIL,
            $wraps => NSLineBreakMode::WORD_WRAPPING,
            default => NSLineBreakMode::CLIPPING,
        });
        $this->view->setMaximumNumberOfLines($wraps ? 0 : 1);
        $this->view->setContentCompressionResistancePriorityForOrientation(
            ($truncated || $wraps) ? 250.0 : 750.0,
            NSLayoutConstraintOrientation::HORIZONTAL,
        );
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->view->setEnabled($enabled);
    }

    protected function destroyNative(): void
    {
        $this->view->removeFromSuperview();
    }
}
