<?php

namespace Surface\Muxing;

use Surface\Contracts\Drawing\PixelMemory;

/**
 * Memory for a frame, mapped through ext-posi and unmapped when it is let go.
 */
final class PixelBuffer
{
    private bool $mapped = true;

    private function __construct(
        private readonly int $address,
        private readonly int $size,
        private readonly int $pitch,
    ) {}

    /**
     * Null when ext-posi is not loaded or the system has no memory to give.
     */
    public static function make(int $pitch, int $rows): ?self
    {
        $size = $pitch * $rows;
        $address = false;

        if ($size > 0 && function_exists('mmap') && defined('MAP_ANON')) {
            $address = mmap(0, $size, PROT_READ | PROT_WRITE, MAP_PRIVATE | MAP_ANON, -1, 0);
        }

        return $address ? new self($address, $size, $pitch) : null;
    }

    public function memory(): PixelMemory
    {
        return new PixelMemory($this->address, $this->pitch);
    }

    public function release(): void
    {
        if ($this->mapped) {
            $this->mapped = false;
            munmap($this->address, $this->size);
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
