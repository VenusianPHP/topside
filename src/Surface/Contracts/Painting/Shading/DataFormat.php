<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * What one element of a data texture is. A shader reads it as it was stored: a whole number, with no
 * filter and no conversion to a fraction.
 */
enum DataFormat
{
    /** One unsigned byte. */
    case UBYTE;

    /** Four unsigned bytes. */
    case UBYTE_4;

    /** One signed 16-bit number, little-endian. */
    case SHORT;

    /**
     * How many bytes one element takes.
     */
    public function bytes(): int
    {
        return match ($this) {
            self::UBYTE => 1,
            self::SHORT => 2,
            self::UBYTE_4 => 4,
        };
    }
}
