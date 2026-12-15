<?php

namespace Surface\Contracts\Media;

/**
 * Sound as it crosses from a decoder to an output: 32-bit floats, interleaved. A frame is one sample
 * for each channel.
 */
final readonly class SoundFormat
{
    /**
     * @param int $rate frames a second
     */
    public function __construct(
        public int $rate,
        public int $channels,
    ) {}

    /**
     * The bytes that frames take.
     */
    public function bytes(int $frames): int
    {
        return $frames * $this->channels * 4;
    }
}
