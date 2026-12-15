<?php

namespace Surface\Contracts\Muxing;

use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;

/**
 * A library that writes pixels of one format as another. Its package adds it to the PixelMuxerManager.
 * It is handed two addresses and a rectangle, and is told nothing of where they come from or go.
 */
interface PixelConverter
{
    /**
     * What the library converts in one go. The answer does not change.
     *
     * @return list<PixelConversion>
     */
    public function conversions(): array;

    /**
     * The bytes from one row of the conversion's target to the next, for memory made to suit the
     * library; in a format whose pixels share bytes down a column, from one row of bytes to the next.
     * A conversion in place is not asked: its rows stay as they are.
     */
    public function pitch(PixelConversion $conversion, int $width): int;

    /**
     * Writes the pixels of $area from the source into the target. Both memories hold a whole frame of
     * $size, and a conversion in place is handed the same memory twice. The area lies inside the frame
     * on whole pixels, and covers every pixel of each byte it touches. More than the area may be written,
     * from the same source.
     *
     * @return bool false when the library refused, as for memory whose address or pitch it cannot write
     */
    public function convert(
        PixelConversion $conversion,
        SurfaceGeometry $size,
        PixelMemory $source,
        PixelMemory $target,
        Rect $area,
    ): bool;

    /**
     * Frees what was kept between conversions, and lets the library go.
     */
    public function release(): void;
}
