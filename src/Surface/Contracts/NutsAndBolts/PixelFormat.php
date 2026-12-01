<?php

namespace Surface\Contracts\NutsAndBolts;

/**
 * How a format packs its pixels. The bit depth and the other parts of a FormatSpec are stated beside it, so one
 * case serves many formats.
 */
enum PixelFormat: string
{
    /** One bit a pixel, one byte for each column of an 8-row page. */
    case MONO_VERTICAL_PAGE = 'mono_vertical_page';

    /** One bit a pixel, row after row. */
    case MONO_HORIZONTAL = 'mono_horizontal';

    /** Row after row, each pixel a color, a gray level or an index code, as the bit depth says. */
    case ROW_MAJOR = 'row_major';

    /** One 1-bit plane for each ink of the palette. */
    case PLANAR = 'planar';
}
