<?php

namespace Jovian\UIToolkits\Appkit\Concerns;

use NSURL;
use CMTime;
use NSRect;
use NSView;
use NSTimer;
use AVPlayer;
use NSRunLoop;
use ObjCTarget;
use ValueError;
use AVPlayerItem;
use AVPlayerView;
use AVPlayerItemStatus;
use NSLayoutConstraint;
use AVPlayerTimeControlStatus;
use AVPlayerViewControlsStyle;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Style;

/**
 * A media widget over an AVPlayer, shown in an AVPlayerView that is put into the view by its address.
 *
 * The player's own controls play and pause it without asking the widget, so while a source is open a
 * timer on the main run loop looks at what the player is doing and posts what changed.
 *
 * Without ext-avkit the widget is an empty view, and every source fails.
 */
trait PlaysWithAVPlayer
{
    protected NSView $view;

    protected ?AVPlayerView $playerView = null;

    protected ?AVPlayer $player = null;

    protected ?AVPlayerItem $item = null;

    protected ?NSTimer $watch = null;

    protected ?ObjCTarget $watcher = null;

    protected NSLayoutConstraint $width;

    protected NSLayoutConstraint $height;

    /** Whether the last mail said that it plays. */
    private bool $toldPlaying = false;

    public function native(): NSView
    {
        return $this->view;
    }

    public function position(): float
    {
        return $this->item ? ($this->seconds($this->player->currentTime()) ?? 0.0) : 0.0;
    }

    public function duration(): ?float
    {
        return $this->item ? $this->seconds($this->item->duration()) : null;
    }

    public function setStyle(Style $style): static
    {
        parent::setStyle($style);
        $this->holdSize($style->fill);

        return $this;
    }

    /**
     * Makes the view. An AVPlayerView has no size of its own, so it is given one, which a size in its
     * style overrides.
     */
    protected function makePlayer(float $width, float $height): void
    {
        $this->holdAt($this->makePlayerView($width, $height), $width, $height);
    }

    /**
     * The player in its AVPlayerView, as the NSView it is; an empty view without ext-avkit.
     */
    protected function makePlayerView(float $width, float $height): NSView
    {
        if (class_exists(AVPlayerView::class)) {
            $this->player = AVPlayer::playerWithPlayerItem(null);
            $this->playerView = AVPlayerView::initWithFrame([0.0, 0.0, $width, $height]);
            $this->playerView->setControlsStyle(AVPlayerViewControlsStyle::NONE);
            $this->playerView->setPlayer($this->player);
            $made = NSView::fromPointer($this->playerView->pointer());
        } else {
            $made = NSView::initWithFrame(new NSRect(0, 0, $width, $height));
        }

        $made->setTranslatesAutoresizingMaskIntoConstraints(false);

        return $made;
    }

    /**
     * Takes a view as the widget's own, at a size it holds until its style or its container says another.
     */
    protected function holdAt(NSView $view, float $width, float $height): void
    {
        $this->view = $view;
        $this->view->setTranslatesAutoresizingMaskIntoConstraints(false);
        $this->width = $this->view->widthAnchor()->constraintEqualToConstant($width);
        $this->height = $this->view->heightAnchor()->constraintEqualToConstant($height);
        $this->holdSize(null);
        $this->width->setActive(true);
        $this->height->setActive(true);
    }

    /**
     * Holds the size at the 750 AppKit's own controls resist being squeezed with, so a crowded window
     * grows to fit a player as it does a button. An axis that fills lets go, below the 200 that
     * stretches it.
     */
    protected function holdSize(?Fill $fill): void
    {
        $this->width->setPriority((($fill === Fill::BOTH) || ($fill === Fill::HORIZONTAL)) ? 1.0 : 750.0);
        $this->height->setPriority((($fill === Fill::BOTH) || ($fill === Fill::VERTICAL)) ? 1.0 : 750.0);
    }

    protected function applySource(?string $source): void
    {
        $this->letGo();

        if (!is_null($source)) {
            if (is_null($this->player)) {
                $this->failed('AppKit plays media through ext-avkit, which is not loaded.');
            } else {
                $this->openSource($source);
            }
        }
    }

    protected function applyPlay(): void
    {
        if ($this->atEnd()) {
            $this->applySeek(0.0);
        }

        $this->player->play();
    }

    protected function applyPause(): void
    {
        $this->player?->pause();
    }

    protected function applySeek(float $seconds): void
    {
        $exactly = $this->player ? CMTimeMake(0, 1) : null;

        $this->player?->seekToTimeToleranceBeforeToleranceAfter(
            CMTimeMakeWithSeconds($seconds, 60_000),
            $exactly,
            $exactly,
        );
    }

    protected function applyControls(bool $controls): void
    {
        $this->playerView?->setControlsStyle(
            $controls ? AVPlayerViewControlsStyle::INLINE : AVPlayerViewControlsStyle::NONE,
        );
    }

    protected function applyVolume(float $volume): void
    {
        $this->player?->setVolume($volume);
    }

    protected function applyMuted(bool $muted): void
    {
        $this->player?->setMuted($muted);
    }

    /**
     * The timer restarts the source at its end, so the player itself has nothing to be told.
     */
    protected function applyLoop(bool $loop): void
    {
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->view->setAlphaValue($enabled ? 1.0 : 0.5);
    }

    protected function destroyNative(): void
    {
        $this->letGo();
        $this->playerView?->setPlayer(null);
        $this->view->removeFromSuperview();
    }

    private function openSource(string $source): void
    {
        $address = null;

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $source) === 1) {
            $address = $source;
        } elseif (is_file($source)) {
            $address = NSURL::fileURLWithPath($source)->absoluteString();
        }

        if (is_null($address)) {
            $this->failed("There is no file [{$source}].");
        } else {
            try {
                $this->item = AVPlayerItem::playerItemWithURL($address);
            } catch (ValueError) {
                $this->failed("[{$source}] is not an address AVFoundation can read.");
            }
        }

        if ($this->item) {
            $this->player->replaceCurrentItemWithPlayerItem($this->item);
            $this->watcher = new ObjCTarget(fn () => $this->look());
            $this->watch = NSTimer::timerWithTimeIntervalTargetSelectorUserInfoRepeats(
                0.05,
                $this->watcher,
                ObjCTarget::ACTION,
                null,
                true,
            );
            NSRunLoop::mainRunLoop()->addTimerForMode($this->watch, NSRunLoopCommonModes);
        }
    }

    private function letGo(): void
    {
        $this->watch?->invalidate();
        $this->watch = null;
        $this->watcher = null;
        $this->player?->pause();
        $this->player?->replaceCurrentItemWithPlayerItem(null);
        $this->item = null;
        $this->toldPlaying = false;
    }

    /**
     * Posts what the player does now, when it is not what was last told. One that waits for more of its
     * source is still playing.
     */
    private function look(): void
    {
        $opened = $this->item?->status();

        if ($opened === AVPlayerItemStatus::FAILED) {
            $error = $this->item->error()['localizedDescription'] ?? "[{$this->source}] could not be played.";
            $this->letGo();
            $this->failed($error);
        } elseif ($opened === AVPlayerItemStatus::READY_TO_PLAY) {
            $doing = $this->player->timeControlStatus();

            if (!$this->toldPlaying && ($doing === AVPlayerTimeControlStatus::PLAYING)) {
                $this->toldPlaying = true;
                $this->startedPlaying();
            } elseif ($this->toldPlaying && ($doing === AVPlayerTimeControlStatus::PAUSED)) {
                $this->stopped();
            }
        }
    }

    /**
     * An AVPlayer pauses itself at the end of its item.
     */
    private function stopped(): void
    {
        if (!$this->atEnd()) {
            $this->toldPlaying = false;
            $this->paused();
        } elseif ($this->loop) {
            $this->applyPlay();
        } else {
            $this->toldPlaying = false;
            $this->ended();
        }
    }

    private function atEnd(): bool
    {
        $duration = $this->duration();

        return !is_null($duration) && ($this->position() >= $duration - 0.05);
    }

    /**
     * Seconds, or null for a time that is unknown or has no end.
     */
    private function seconds(CMTime $time): ?float
    {
        $seconds = CMTimeGetSeconds($time);

        return is_finite($seconds) ? $seconds : null;
    }
}
