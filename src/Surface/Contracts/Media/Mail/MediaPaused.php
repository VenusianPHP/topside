<?php

namespace Surface\Contracts\Media\Mail;

use Surface\Contracts\Media\MediaPlayer;

/**
 * The source was paused.
 */
final readonly class MediaPaused implements MediaMail
{
    public function __construct(
        public MediaPlayer $player,
    ) {}

    public function player(): MediaPlayer
    {
        return $this->player;
    }
}
