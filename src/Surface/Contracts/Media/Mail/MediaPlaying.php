<?php

namespace Surface\Contracts\Media\Mail;

use Surface\Contracts\Media\MediaPlayer;

/**
 * The source began to play, or plays on.
 */
final readonly class MediaPlaying implements MediaMail
{
    public function __construct(
        public MediaPlayer $player,
    ) {}

    public function player(): MediaPlayer
    {
        return $this->player;
    }
}
