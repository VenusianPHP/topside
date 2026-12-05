<?php

namespace Surface\Contracts\Typography;

/**
 * How a glyph mask holds its coverage, and how many bytes a pixel takes. Four equal bytes are white at that coverage,
 * premultiplied, in every channel order: the form a library whose images are all 32-bit takes.
 */
enum MaskDepth: int
{
    /** One byte of coverage a pixel. */
    case ONE_BYTE = 1;

    /** The byte of coverage four times a pixel. */
    case FOUR_BYTES = 4;
}
