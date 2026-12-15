<?php

namespace Surface\Contracts\Media;

/**
 * What a player is doing with its source.
 */
enum MediaStatus
{
    /** it has no source */
    case EMPTY;

    /** the source is being opened; its length and its picture are not known yet */
    case OPENING;

    /** opened, and not played yet */
    case READY;

    case PLAYING;

    case PAUSED;

    /** played to its end */
    case ENDED;

    /** the source cannot be played */
    case FAILED;

    /**
     * Whether the source goes on by itself, with nothing asked of the player.
     */
    public function busy(): bool
    {
        return match ($this) {
            self::OPENING, self::PLAYING => true,
            default => false,
        };
    }
}
