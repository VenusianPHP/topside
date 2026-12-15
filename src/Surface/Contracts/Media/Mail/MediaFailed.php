<?php

namespace Surface\Contracts\Media\Mail;

use Surface\Contracts\Media\MediaPlayer;

/**
 * The source cannot be played.
 */
final readonly class MediaFailed implements MediaMail
{
    public function __construct(
        public MediaPlayer $player,
        public string $error,
    ) {}

    public function player(): MediaPlayer
    {
        return $this->player;
    }
}
