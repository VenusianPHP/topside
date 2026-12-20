<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\StrokeCap;
use Surface\Contracts\Drawing\Commands\StrokeJoin;

/**
 * Turns the contours of a stroked path into polygons whose union is the stroke: a quadrilateral for
 * each segment, a join at each corner, a cap at each open end. Every polygon winds the same way, so
 * filled together by the non-zero rule they add up and never cancel. The stroke's dashes were cut
 * into the contours before.
 */
final class StrokeOutliner
{
    /**
     * @param list<array{points: list<array{0: float, 1: float}>, closed: bool}> $contours
     * @param float $tolerance how far a round join or cap may stray from its circle, in the same units
     * @return list<list<array{0: float, 1: float}>>
     */
    public static function outline(array $contours, Stroke $stroke, float $tolerance): array
    {
        $polygons = [];
        $half = $stroke->width / 2.0;

        if ($half <= 0.0) {
            return [];
        }

        foreach ($contours as $contour) {
            $points = self::distinct($contour['points'], $contour['closed']);
            $closed = $contour['closed'] && (count($points) > 2);
            $count = count($points);

            if ($count === 1) {
                array_push($polygons, ...self::dot($points[0], $half, $stroke->cap, $tolerance));

                continue;
            }

            $segments = $closed ? $count : $count - 1;

            for ($i = 0; $i < $segments; $i++) {
                $a = $points[$i];
                $b = $points[($i + 1) % $count];
                [$nx, $ny] = self::normal($a, $b);
                $polygons[] = [
                    [$a[0] + $nx * $half, $a[1] + $ny * $half],
                    [$b[0] + $nx * $half, $b[1] + $ny * $half],
                    [$b[0] - $nx * $half, $b[1] - $ny * $half],
                    [$a[0] - $nx * $half, $a[1] - $ny * $half],
                ];
            }

            $first_join = $closed ? 0 : 1;
            $last_join = $closed ? $count - 1 : $count - 2;

            for ($i = $first_join; $i <= $last_join; $i++) {
                $join = self::join(
                    $points[($i - 1 + $count) % $count],
                    $points[$i],
                    $points[($i + 1) % $count],
                    $half,
                    $stroke,
                    $tolerance,
                );

                if (!is_null($join)) {
                    $polygons[] = $join;
                }
            }

            if (!$closed) {
                array_push($polygons, ...self::cap($points[1], $points[0], $half, $stroke->cap, $tolerance));
                array_push($polygons, ...self::cap($points[$count - 2], $points[$count - 1], $half, $stroke->cap, $tolerance));
            }
        }

        return array_map(self::wound(...), $polygons);
    }

    /**
     * The points with each one that repeats the one before left out, and a closed contour's last point
     * left out when it is its first.
     *
     * @param list<array{0: float, 1: float}> $points
     * @return list<array{0: float, 1: float}>
     */
    private static function distinct(array $points, bool $closed): array
    {
        $results = [];

        foreach ($points as $point) {
            $last = end($results);

            if (($last === false) || (abs($last[0] - $point[0]) > 1e-9) || (abs($last[1] - $point[1]) > 1e-9)) {
                $results[] = $point;
            }
        }

        if ($closed && (count($results) > 1)) {
            $first = $results[0];
            $last = $results[count($results) - 1];

            if ((abs($last[0] - $first[0]) <= 1e-9) && (abs($last[1] - $first[1]) <= 1e-9)) {
                array_pop($results);
            }
        }

        return $results;
    }

    /**
     * The unit normal of the segment from $a to $b, to its left.
     *
     * @param array{0: float, 1: float} $a
     * @param array{0: float, 1: float} $b
     * @return array{0: float, 1: float}
     */
    private static function normal(array $a, array $b): array
    {
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $length = sqrt($dx * $dx + $dy * $dy);

        return [-$dy / $length, $dx / $length];
    }

    /**
     * The join at $at, on the outer side of the turn from $before to $after; null where the line goes
     * straight on.
     *
     * @param array{0: float, 1: float} $before
     * @param array{0: float, 1: float} $at
     * @param array{0: float, 1: float} $after
     * @return list<array{0: float, 1: float}>|null
     */
    private static function join(array $before, array $at, array $after, float $half, Stroke $stroke, float $tolerance): ?array
    {
        $in = self::normal($before, $at);
        $out = self::normal($at, $after);
        $cross = ($at[0] - $before[0]) * ($after[1] - $at[1]) - ($at[1] - $before[1]) * ($after[0] - $at[0]);

        if (abs($cross) < 1e-12) {
            return null;
        }

        $side = ($cross > 0.0) ? -1.0 : 1.0;
        $start = [$at[0] + $side * $in[0] * $half, $at[1] + $side * $in[1] * $half];
        $end = [$at[0] + $side * $out[0] * $half, $at[1] + $side * $out[1] * $half];

        if ($stroke->join === StrokeJoin::ROUND) {
            return self::circle($at, $half, $tolerance);
        }

        $cos = $in[0] * $out[0] + $in[1] * $out[1];
        $miter = ($stroke->join === StrokeJoin::MITER) && ((1.0 + $cos) > 1e-9)
            && (sqrt(2.0 / (1.0 + $cos)) <= $stroke->miter_limit);

        if ($miter) {
            $scale = $side * $half / (1.0 + $cos);
            $tip = [$at[0] + ($in[0] + $out[0]) * $scale, $at[1] + ($in[1] + $out[1]) * $scale];

            return [$at, $start, $tip, $end];
        }

        return [$at, $start, $end];
    }

    /**
     * The cap at $end of the segment that comes from $from.
     *
     * @param array{0: float, 1: float} $from
     * @param array{0: float, 1: float} $end
     * @return list<list<array{0: float, 1: float}>>
     */
    private static function cap(array $from, array $end, float $half, StrokeCap $cap, float $tolerance): array
    {
        [$nx, $ny] = self::normal($from, $end);
        $dx = $ny;
        $dy = -$nx;

        return match ($cap) {
            StrokeCap::BUTT => [],
            StrokeCap::ROUND => [self::circle($end, $half, $tolerance)],
            StrokeCap::SQUARE => [[
                [$end[0] + $nx * $half, $end[1] + $ny * $half],
                [$end[0] + $nx * $half + $dx * $half, $end[1] + $ny * $half + $dy * $half],
                [$end[0] - $nx * $half + $dx * $half, $end[1] - $ny * $half + $dy * $half],
                [$end[0] - $nx * $half, $end[1] - $ny * $half],
            ]],
        };
    }

    /**
     * What a contour of one point leaves: a dot for a round cap, a square for a square cap, nothing
     * for a butt cap.
     *
     * @param array{0: float, 1: float} $at
     * @return list<list<array{0: float, 1: float}>>
     */
    private static function dot(array $at, float $half, StrokeCap $cap, float $tolerance): array
    {
        return match ($cap) {
            StrokeCap::BUTT => [],
            StrokeCap::ROUND => [self::circle($at, $half, $tolerance)],
            StrokeCap::SQUARE => [[
                [$at[0] - $half, $at[1] - $half],
                [$at[0] + $half, $at[1] - $half],
                [$at[0] + $half, $at[1] + $half],
                [$at[0] - $half, $at[1] + $half],
            ]],
        };
    }

    /**
     * A circle as a polygon whose sides stray from it by no more than the tolerance.
     *
     * @param array{0: float, 1: float} $center
     * @return list<array{0: float, 1: float}>
     */
    private static function circle(array $center, float $radius, float $tolerance): array
    {
        $ratio = max(-1.0, min(1.0, 1.0 - $tolerance / $radius));
        $sides = (int) max(8, min(256, ceil(M_PI / max(acos($ratio), 1e-6))));
        $points = [];

        for ($i = 0; $i < $sides; $i++) {
            $angle = 2.0 * M_PI * $i / $sides;
            $points[] = [$center[0] + cos($angle) * $radius, $center[1] + sin($angle) * $radius];
        }

        return $points;
    }

    /**
     * The polygon turned, where it must be, so its area is positive.
     *
     * @param list<array{0: float, 1: float}> $polygon
     * @return list<array{0: float, 1: float}>
     */
    private static function wound(array $polygon): array
    {
        $area = 0.0;
        $count = count($polygon);

        for ($i = 0; $i < $count; $i++) {
            $a = $polygon[$i];
            $b = $polygon[($i + 1) % $count];
            $area += $a[0] * $b[1] - $b[0] * $a[1];
        }

        return ($area < 0.0) ? array_reverse($polygon) : $polygon;
    }
}
