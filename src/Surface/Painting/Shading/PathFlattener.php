<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\PathVerb;

/**
 * Cuts a path into contours of straight lines, in the path's own units. A cubic is cut into enough
 * lines that none strays from it by more than the tolerance (Wang's formula, as PathDasher cuts one).
 */
final class PathFlattener
{
    /**
     * @return list<array{points: list<array{0: float, 1: float}>, closed: bool}>
     */
    public static function flatten(Path $path, float $tolerance): array
    {
        $contours = [];
        $points = [];
        $index = 0;
        $coordinates = $path->points;

        foreach ($path->verbs as $verb) {
            if ($verb === PathVerb::MOVE->value) {
                if (count($points) > 1) {
                    $contours[] = ['points' => $points, 'closed' => false];
                }

                $points = [[$coordinates[$index], $coordinates[$index + 1]]];
                $index += 2;
            } elseif ($verb === PathVerb::LINE->value) {
                $points[] = [$coordinates[$index], $coordinates[$index + 1]];
                $index += 2;
            } elseif ($verb === PathVerb::CUBIC->value) {
                $start = empty($points) ? [$coordinates[$index], $coordinates[$index + 1]] : $points[count($points) - 1];

                foreach (self::cubic(
                    $start,
                    [$coordinates[$index], $coordinates[$index + 1]],
                    [$coordinates[$index + 2], $coordinates[$index + 3]],
                    [$coordinates[$index + 4], $coordinates[$index + 5]],
                    $tolerance,
                ) as $point) {
                    $points[] = $point;
                }

                $index += 6;
            } elseif (($verb === PathVerb::CLOSE->value) && !empty($points)) {
                $first = $points[0];

                if (count($points) > 1) {
                    $contours[] = ['points' => $points, 'closed' => true];
                }

                $points = [$first];
            }
        }

        if (count($points) > 1) {
            $contours[] = ['points' => $points, 'closed' => false];
        }

        return $contours;
    }

    /**
     * The cubic's points after its start.
     *
     * @param array{0: float, 1: float} $p0
     * @param array{0: float, 1: float} $p1
     * @param array{0: float, 1: float} $p2
     * @param array{0: float, 1: float} $p3
     * @return list<array{0: float, 1: float}>
     */
    private static function cubic(array $p0, array $p1, array $p2, array $p3, float $tolerance): array
    {
        $ddx = max(abs($p0[0] - 2.0 * $p1[0] + $p2[0]), abs($p1[0] - 2.0 * $p2[0] + $p3[0]));
        $ddy = max(abs($p0[1] - 2.0 * $p1[1] + $p2[1]), abs($p1[1] - 2.0 * $p2[1] + $p3[1]));
        $deviation = sqrt($ddx * $ddx + $ddy * $ddy);
        $steps = (int) min(1024, max(1, ceil(sqrt(0.75 * $deviation / $tolerance))));
        $points = [];

        for ($step = 1; $step <= $steps; $step++) {
            $t = $step / $steps;
            $u = 1.0 - $t;
            $a = $u * $u * $u;
            $b = 3.0 * $u * $u * $t;
            $c = 3.0 * $u * $t * $t;
            $d = $t * $t * $t;

            $points[] = [
                $a * $p0[0] + $b * $p1[0] + $c * $p2[0] + $d * $p3[0],
                $a * $p0[1] + $b * $p1[1] + $c * $p2[1] + $d * $p3[1],
            ];
        }

        return $points;
    }
}
