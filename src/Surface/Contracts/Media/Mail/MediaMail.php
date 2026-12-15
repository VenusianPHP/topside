<?php

namespace Surface\Contracts\Media\Mail;

use Surface\Contracts\Media\MediaPlayer;

/**
 * Mail about what a player is doing now. A listener for this interface hears all of it.
 */
interface MediaMail
{
    public function player(): MediaPlayer;
}
