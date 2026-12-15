<?php

namespace Venusian\Topside\Tests\Fixtures\Media;

use Surface\Contracts\Media\SoundFormat;
use Surface\Contracts\Media\PlaysSamples;

/**
 * An output with no library, which holds a quarter of a second. What it was given is heard when the
 * test says so.
 */
class TestSoundOutput implements PlaysSamples
{
    public bool $playing = false;

    public bool $closed = false;

    public float $volume = 1.0;

    private int $held = 0;

    public function open(int $rate, int $channels): ?SoundFormat
    {
        return new SoundFormat(1000, 2);
    }

    public function hear(float $seconds): void
    {
        $this->held = $this->playing ? max(0, $this->held - (int) round($seconds * 1000)) : $this->held;
    }

    public function room(): int
    {
        return 250 - $this->held;
    }

    public function address(): int
    {
        return 0x1000;
    }

    public function wrote(int $frames): void
    {
        $this->held += $frames;
    }

    public function queued(): float
    {
        return $this->held / 1000;
    }

    public function start(): void
    {
        $this->playing = true;
    }

    public function pause(): void
    {
        $this->playing = false;
    }

    public function clear(): void
    {
        $this->held = 0;
    }

    public function setVolume(float $volume): void
    {
        $this->volume = $volume;
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
