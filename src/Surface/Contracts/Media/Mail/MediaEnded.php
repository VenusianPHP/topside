<?php

namespace Surface\Contracts\Media\Mail;

use Surface\Contracts\Media\MediaPlayer;

/**
 * The source played to its end. One that loops never does.
 */
final readonly class MediaEnded implements MediaMail
{
    public function __construct(
        public MediaPlayer $player,
    ) {}

    public function player(): MediaPlayer
    {
        return $this->player;
    }
}
