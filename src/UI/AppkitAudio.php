<?php

namespace Jovian\UIToolkits\Appkit\UI;

use Surface\Toolkits\UI\TKAudio;
use Jovian\UIToolkits\Appkit\Concerns\PlaysWithAVPlayer;

/**
 * A recording in an AVPlayerView as high as its controls. Without controls it is hidden, which takes it
 * out of its row or column, and still plays.
 */
class AppkitAudio extends TKAudio
{
    use PlaysWithAVPlayer {
        applyControls as private applyPlayerControls;
    }

    protected function bootstrapNative(): void
    {
        $this->makePlayer(320.0, 44.0);
        $this->view->setHidden(true);
    }

    protected function applyControls(bool $controls): void
    {
        $this->applyPlayerControls($controls);
        $this->applyVisible($this->isVisible());
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible || !$this->controls);
    }
}
