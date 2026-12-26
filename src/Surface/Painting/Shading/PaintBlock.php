<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;

/**
 * The block of values every role's shader is given, as std140 lays it out, in 432 bytes:
 *
 *     layout(std140, set = 0, binding = 0) uniform Paint {
 *         vec4 viewport;          //   0: clip = vec4(position * viewport.xy + viewport.zw, 0, 1)
 *         vec4 paint_x;           //  16: paint.x = dot(paint_x.xyz, vec3(coord, 1))
 *         vec4 paint_y;           //  32: paint.y = dot(paint_y.xyz, vec3(coord, 1))
 *         vec4 color;             //  48: premultiplied
 *         vec4 points;            //  64: linear x0 y0 x1 y1; radial cx cy fx fy
 *         vec4 params;            //  80: radius, focal radius, opacity, spread (0 pad, 1 repeat, 2 reflect)
 *         uvec4 counts;           //  96: stops, 1 when the image is read with its rows turned over
 *         vec4 stop_colors[16];   // 112: premultiplied
 *         vec4 stop_offsets[4];   // 368: sixteen offsets, four to a vec4
 *     };
 *
 * A gradient's points are where the paint matrix takes coord. An image is read at the paint matrix's
 * point, which runs 0 to 1 across it.
 */
final class PaintBlock
{
    public static function size(): int
    {
        return 432;
    }

    /**
     * The most stops a gradient is drawn with.
     */
    public static function stops(): int
    {
        return 16;
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float} $viewport
     */
    public static function solid(array $viewport, int $color, float $opacity = 1.0): string
    {
        return self::pack($viewport, Matrix::identity(), self::premultiplied($color), [0.0, 0.0, 0.0, 0.0], [0.0, 0.0, $opacity, 0.0], [], false);
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float} $viewport
     */
    public static function linear(array $viewport, LinearGradient $gradient, float $opacity = 1.0): string
    {
        return self::pack(
            $viewport,
            Matrix::identity(),
            [0.0, 0.0, 0.0, 0.0],
            [$gradient->x0, $gradient->y0, $gradient->x1, $gradient->y1],
            [0.0, 0.0, $opacity, (float) $gradient->spread->value],
            $gradient->stops,
            false,
        );
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float} $viewport
     */
    public static function radial(array $viewport, RadialGradient $gradient, float $opacity = 1.0): string
    {
        return self::pack(
            $viewport,
            Matrix::identity(),
            [0.0, 0.0, 0.0, 0.0],
            [$gradient->cx, $gradient->cy, $gradient->fx, $gradient->fy],
            [$gradient->radius, $gradient->focal_radius, $opacity, (float) $gradient->spread->value],
            $gradient->stops,
            false,
        );
    }

    /**
     * The tint is opaque white unless one is given: 0xFFFFFFFF written as a shift, which is an int
     * where an int is 32 bits too.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $viewport
     * @param Matrix $paint takes coord to the point the image is read at, 0 to 1 across it
     */
    public static function image(array $viewport, Matrix $paint, float $opacity, Spread $spread, bool $turned_over, int $tint = 0xFF << 24 | 0xFFFFFF): string
    {
        return self::pack($viewport, $paint, self::premultiplied($tint), [0.0, 0.0, 0.0, 0.0], [0.0, 0.0, $opacity, (float) $spread->value], [], $turned_over);
    }

    /**
     * Straight 0xAARRGGBB as four premultiplied floats.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public static function premultiplied(int $color): array
    {
        $alpha = (($color >> 24) & 0xFF) / 255.0;

        return [
            (($color >> 16) & 0xFF) / 255.0 * $alpha,
            (($color >> 8) & 0xFF) / 255.0 * $alpha,
            ($color & 0xFF) / 255.0 * $alpha,
            $alpha,
        ];
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float} $viewport
     * @param array{0: float, 1: float, 2: float, 3: float} $color
     * @param array{0: float, 1: float, 2: float, 3: float} $points
     * @param array{0: float, 1: float, 2: float, 3: float} $params
     * @param list<ColorStop> $stops
     */
    private static function pack(array $viewport, Matrix $paint, array $color, array $points, array $params, array $stops, bool $turned_over): string
    {
        $stops = array_slice(array_values($stops), 0, self::stops());
        $colors = [];
        $offsets = array_fill(0, self::stops(), 0.0);

        foreach ($stops as $index => $stop) {
            array_push($colors, ...self::premultiplied($stop->color));
            $offsets[$index] = $stop->offset;
        }

        $colors = array_pad($colors, self::stops() * 4, 0.0);

        return pack('g*', ...$viewport)
            .pack('g*', $paint->xx, $paint->xy, $paint->x0, 0.0)
            .pack('g*', $paint->yx, $paint->yy, $paint->y0, 0.0)
            .pack('g*', ...$color)
            .pack('g*', ...$points)
            .pack('g*', ...$params)
            .pack('V*', count($stops), $turned_over ? 1 : 0, 0, 0)
            .pack('g*', ...$colors)
            .pack('g*', ...$offsets);
    }
}
