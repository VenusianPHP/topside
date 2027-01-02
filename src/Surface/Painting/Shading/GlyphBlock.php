<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Drawing\Commands\Matrix;

/**
 * The block of values a font shader is given, as std140 lays it out, in 64 bytes:
 *
 *     layout(std140, set = 0, binding = 0) uniform Glyphs {
 *         vec4 viewport;   //  0: clip = vec4(pixels * viewport.xy + viewport.zw, 0, 1)
 *         vec4 linear;     // 16: pixels = mat2(linear.xy, linear.zw) * units + origin.xy
 *         vec4 origin;     // 32: the run's origin in pixels; zw are 0
 *         vec4 color;      // 48: premultiplied
 *     };
 *
 * Beside it the shader is given the page its shapes are on at binding 1, and for each glyph, stepped by
 * instance, the record ShapedPart describes: its place at location 0, its box at location 1, where its
 * shape starts at location 2 and the driver's own number at location 3. Four corners of a strip are drawn
 * for each, so the vertex stage makes the corner from its index.
 */
final class GlyphBlock
{
    public static function size(): int
    {
        return 64;
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float} $viewport
     * @param Matrix $placed takes the records' units to pixels, the run's origin included
     */
    public static function pack(array $viewport, Matrix $placed, int $color): string
    {
        return pack('g*', ...$viewport)
            .pack('g*', $placed->xx, $placed->yx, $placed->xy, $placed->yy)
            .pack('g*', $placed->x0, $placed->y0, 0.0, 0.0)
            .pack('g*', ...PaintBlock::premultiplied($color));
    }
}
