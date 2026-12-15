<?php

namespace Surface\Contracts\Media;

/**
 * A library that mixes many sounds and plays them. Its package adds it to the SoundEngineManager.
 */
interface PlaysSounds
{
    /**
     * @param bool $stream whether the file is read as it plays, as for music, and not all at once
     * @return Sound|null null when the library cannot play the file
     */
    public function load(string $file, bool $stream = false): ?Sound;

    /**
     * @param float $volume 0.0 to 1.0, over every sound
     */
    public function setVolume(float $volume): void;

    /**
     * Frees the voices that ended. Called once each turn of the loop.
     */
    public function turn(): void;

    /**
     * Whether any voice is playing.
     */
    public function playing(): bool;

    /**
     * Stops every voice, frees every sound, and lets the library go.
     */
    public function release(): void;
}
