<?php

namespace Surface\Painting;

use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;

/**
 * Turns a REPEAT or REFLECT gradient into a PAD gradient that looks the same over a region: its
 * stops are laid out once per period the region reaches, mirrored on odd periods for REFLECT, and
 * its end points (or circles) are moved out to the first and last period.
 */
class GradientSpreader
{
    /**
     * The most periods one expanded gradient holds.
     */
    public static function maximumPeriods(): int
    {
        return 512;
    }

    /**
     * The periods `[first, last)` of the gradient line that the region, given in the gradient's
     * own space, reaches.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function linearPeriods(LinearGradient $gradient, Rect $region): ?array
    {
        $dx = $gradient->x1 - $gradient->x0;
        $dy = $gradient->y1 - $gradient->y0;
        $length_squared = $dx * $dx + $dy * $dy;

        if ($length_squared < 1e-12) {
            return null;
        }

        $positions = [];

        foreach (static::corners($region) as [$x, $y]) {
            $positions[] = (($x - $gradient->x0) * $dx + ($y - $gradient->y0) * $dy) / $length_squared;
        }

        return static::periods(min($positions), max($positions));
    }

    public static function linear(LinearGradient $gradient, int $first, int $last): LinearGradient
    {
        $dx = $gradient->x1 - $gradient->x0;
        $dy = $gradient->y1 - $gradient->y0;

        return new LinearGradient(
            $gradient->x0 + $first * $dx,
            $gradient->y0 + $first * $dy,
            $gradient->x0 + $last * $dx,
            $gradient->y0 + $last * $dy,
            static::stops($gradient->stops, $gradient->spread, $first, $last),
            Spread::PAD,
        );
    }

    /**
     * The periods of a radial gradient the region reaches. A radial gradient is the family of
     * circles from the focal circle (t = 0) to the outer circle (t = 1); it starts at the period
     * where those circles still have a radius.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function radialPeriods(RadialGradient $gradient, Rect $region): ?array
    {
        $dx = $gradient->cx - $gradient->fx;
        $dy = $gradient->cy - $gradient->fy;
        $dr = $gradient->radius - $gradient->focal_radius;

        if ($dr <= 1e-9) {
            return null;
        }

        $first = (int) ceil(-$gradient->focal_radius / $dr - 1e-9);
        $a = $dr * $dr - ($dx * $dx + $dy * $dy);
        $furthest = 1.0;

        foreach (static::corners($region) as [$x, $y]) {
            $qx = $x - $gradient->fx;
            $qy = $y - $gradient->fy;
            $q_squared = $qx * $qx + $qy * $qy;

            if ($a > 1e-9) {
                $b = $qx * $dx + $qy * $dy + $gradient->focal_radius * $dr;
                $t = (-$b + sqrt(max(0.0, $b * $b + $a * ($q_squared - $gradient->focal_radius ** 2)))) / $a;
            } else {
                $t = (sqrt($q_squared) + sqrt($dx * $dx + $dy * $dy)) / $dr;
            }

            $furthest = max($furthest, $t);
        }

        return static::periods((float) $first, $furthest);
    }

    public static function radial(RadialGradient $gradient, int $first, int $last): RadialGradient
    {
        $dx = $gradient->cx - $gradient->fx;
        $dy = $gradient->cy - $gradient->fy;
        $dr = $gradient->radius - $gradient->focal_radius;

        return new RadialGradient(
            $gradient->fx + $last * $dx,
            $gradient->fy + $last * $dy,
            $gradient->focal_radius + $last * $dr,
            $gradient->fx + $first * $dx,
            $gradient->fy + $first * $dy,
            max(0.0, $gradient->focal_radius + $first * $dr),
            static::stops($gradient->stops, $gradient->spread, $first, $last),
            Spread::PAD,
        );
    }

    /**
     * The stops laid out over the periods `[first, last)`, each period squeezed into its share of
     * 0 to 1. Each period is given stops at its own 0 and 1, so the colour before the first stop and
     * after the last holds up to the period's edges as the spread mode requires.
     *
     * @param list<ColorStop> $stops
     * @return list<ColorStop>
     */
    public static function stops(array $stops, Spread $spread, int $first, int $last): array
    {
        $sorted = $stops;
        usort($sorted, fn(ColorStop $left, ColorStop $right) => $left->offset <=> $right->offset);

        if (empty($sorted)) {
            return [];
        }

        $start = $sorted[0];
        $end = $sorted[count($sorted) - 1];

        if ($start->offset > 0.0) {
            array_unshift($sorted, new ColorStop(0.0, $start->color));
        }

        if ($end->offset < 1.0) {
            $sorted[] = new ColorStop(1.0, $end->color);
        }

        $count = $last - $first;
        $laid_out = [];

        for ($period = $first; $period < $last; $period++) {
            $mirrored = $spread === Spread::REFLECT && (($period % 2) + 2) % 2 === 1;
            $period_stops = $mirrored ? array_reverse($sorted) : $sorted;

            foreach ($period_stops as $stop) {
                $offset = $mirrored ? 1.0 - $stop->offset : $stop->offset;
                $laid_out[] = new ColorStop(($period - $first + $offset) / $count, $stop->color);
            }
        }

        return $laid_out;
    }

    /**
     * @return array{0: int, 1: int}
     */
    protected static function periods(float $lowest, float $highest): array
    {
        $first = (int) floor($lowest);
        $last = (int) ceil($highest);

        if ($last <= $first) {
            $last = $first + 1;
        }

        if ($last - $first > static::maximumPeriods()) {
            $last = $first + static::maximumPeriods();
        }

        return [$first, $last];
    }

    /**
     * @return list<array{0: float, 1: float}>
     */
    protected static function corners(Rect $region): array
    {
        return [
            [$region->x, $region->y],
            [$region->x + $region->width, $region->y],
            [$region->x, $region->y + $region->height],
            [$region->x + $region->width, $region->y + $region->height],
        ];
    }
}
