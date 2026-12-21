<?php

namespace Jovian\UIToolkits\Appkit\UI;

use Surface\Toolkits\UI\TKVideo;
use Jovian\UIToolkits\Appkit\Concerns\PlaysWithAVPlayer;

/**
 * A video in an AVPlayerView. It is 320 by 180 until its style or its container gives it a size.
 */
class AppkitVideo extends TKVideo
{
    use PlaysWithAVPlayer;

    protected function bootstrapNative(): void
    {
        $this->makePlayer(320.0, 180.0);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }
}
