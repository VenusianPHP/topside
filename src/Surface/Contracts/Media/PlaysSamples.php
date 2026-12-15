<?php

namespace Surface\Contracts\Media;

/**
 * A library that plays the sound it is given, with no idea where it came from. Its package adds it to
 * the SoundOutputManager, and one is made for each source that is played. Every call is made on the
 * loop's thread. One that is let go closes itself.
 */
interface PlaysSamples
{
    /**
     * Opens the system's sound device, paused.
     *
     * @return SoundFormat|null the format it takes, as near as it can to what was asked; null when
     *                          there is no device it can open
     */
    public function open(int $rate, int $channels): ?SoundFormat;

    /**
     * The frames it can be given now.
     */
    public function room(): int;

    /**
     * Where the next frames go. As many as room() says fit there in one piece, and any thread may write
     * them.
     */
    public function address(): int;

    /**
     * Says that frames were put at address().
     */
    public function wrote(int $frames): void;

    /**
     * The seconds of sound it was given that are not heard yet, the device's own delay included.
     */
    public function queued(): float;

    /**
     * Plays what it was given, and what it is given from here on.
     */
    public function start(): void;

    public function pause(): void;

    /**
     * Drops what it was given and was not heard.
     */
    public function clear(): void;

    /**
     * Turns it down, where the sound system can. Silence is written by the decoder too, so 0.0 is
     * silent on any of them.
     *
     * @param float $volume 0.0 to 1.0
     */
    public function setVolume(float $volume): void;

    public function close(): void;
}
