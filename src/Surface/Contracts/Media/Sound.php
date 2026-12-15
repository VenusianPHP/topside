<?php

namespace Surface\Contracts\Media;

/**
 * A sound that is loaded, and can be played as often as it is asked for, over itself too.
 */
interface Sound
{
    /**
     * @param float $volume 0.0 to 1.0
     * @return Voice|null null when the library did not play it
     */
    public function play(float $volume = 1.0, bool $loop = false): ?Voice;

    /**
     * Seconds; null when the library does not know.
     */
    public function duration(): ?float;

    /**
     * Stops its voices and frees it.
     */
    public function release(): void;
}
