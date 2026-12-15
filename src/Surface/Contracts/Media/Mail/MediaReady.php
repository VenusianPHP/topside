<?php

namespace Surface\Contracts\Media\Mail;

use Surface\Contracts\Media\MediaPlayer;

/**
 * The source is open, and its length and picture are known where it has them.
 */
final readonly class MediaReady implements MediaMail
{
    public function __construct(
        public MediaPlayer $player,
    ) {}

    public function player(): MediaPlayer
    {
        return $this->player;
    }
}
