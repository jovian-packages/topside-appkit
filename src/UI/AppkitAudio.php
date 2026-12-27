<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSView;
use Surface\Toolkits\UI\TKAudio;
use Jovian\UIToolkits\Appkit\Concerns\PlaysWithAVPlayer;

/**
 * A recording as AVKit's control bar and nothing else: 31 points high, with rounded corners. Without
 * controls it is hidden, which takes it out of its row or column, and still plays.
 *
 * An AVPlayerView with inline controls draws that bar 6 points in from its left, right and bottom, over
 * a gray field with a sign for sound, and keeps a second bar's holder 6 points under its top that takes
 * the mouse even while that bar is hidden. So the player is 74 points high, which keeps the holder off
 * the bar, and sits in a view that shows the bar's own rectangle and clips the rest away.
 */
class AppkitAudio extends TKAudio
{
    use PlaysWithAVPlayer {
        applyControls as private applyPlayerControls;
    }

    protected function bootstrapNative(): void
    {
        $player = $this->makePlayerView(332.0, 74.0);
        $bar = NSView::initWithFrame(new NSRect(0, 0, 320.0, 31.0));
        $bar->setClipsToBounds(true);
        $bar->setWantsLayer(true);
        $bar->layer()?->setCornerRadius(8.0);
        $bar->layer()?->setMasksToBounds(true);
        $bar->addSubview($player);
        $player->heightAnchor()->constraintEqualToConstant(74.0)->setActive(true);
        $player->leadingAnchor()->constraintEqualToAnchorConstant($bar->leadingAnchor(), -6.0)->setActive(true);
        $player->trailingAnchor()->constraintEqualToAnchorConstant($bar->trailingAnchor(), 6.0)->setActive(true);
        $player->bottomAnchor()->constraintEqualToAnchorConstant($bar->bottomAnchor(), 6.0)->setActive(true);

        $this->holdAt($bar, 320.0, 31.0);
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
