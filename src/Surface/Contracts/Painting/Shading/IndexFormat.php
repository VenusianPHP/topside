<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * How one index is stored: an unsigned whole number, little-endian.
 */
enum IndexFormat: string
{
    case UINT_16 = 'uint-16';

    case UINT_32 = 'uint-32';

    /**
     * The bytes one index takes.
     */
    public function bytes(): int
    {
        return match ($this) {
            self::UINT_16 => 2,
            self::UINT_32 => 4,
        };
    }
}
