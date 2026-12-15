<?php

namespace Surface\Media\Decoding;

use Surface\Muxing\PixelBuffer;
use Surface\Contracts\Media\VideoFrame;
use Surface\Contracts\Drawing\PixelMemory;

/**
 * Memory for a fixed number of pictures, each lent to one frame at a time. A frame that is still held
 * keeps the pool, so its memory outlives the player it came from.
 */
class FramePool
{
    /** @var array<int, PixelBuffer> */
    private array $buffers = [];

    /** @var array<int, true> the buffers nobody has */
    private array $free = [];

    public function __construct(
        private readonly int $width,
        private readonly int $height,
        private readonly int $pictures,
    ) {}

    /**
     * Whether there is memory for any picture at all.
     */
    public function ready(): bool
    {
        if (!is_null($buffer = $this->take())) {
            $this->give($buffer);
        }

        return !is_null($buffer);
    }

    /**
     * A buffer nobody has, by its number; null when every one is taken or the system has no memory.
     */
    public function take(): ?int
    {
        $results = array_key_first($this->free);

        if (is_null($results) && (count($this->buffers) < $this->pictures)) {
            // Rows begin at a multiple of 64 bytes, which the widest vector instructions read whole.
            $pitch = ($this->width * 4 + 63) & ~63;

            if ($buffer = PixelBuffer::make($pitch, $this->height)) {
                $results = count($this->buffers);
                $this->buffers[$results] = $buffer;
            }
        }

        if (!is_null($results)) {
            unset($this->free[$results]);
        }

        return $results;
    }

    public function give(int $number): void
    {
        $this->free[$number] = true;
    }

    public function memory(int $number): PixelMemory
    {
        return $this->buffers[$number]->memory();
    }

    /**
     * The picture in a taken buffer, which gives the buffer back once nothing holds it.
     */
    public function frame(int $number, float $time): VideoFrame
    {
        return new VideoFrame($this->width, $this->height, $this->memory($number), $time, fn() => $this->give($number));
    }
}
