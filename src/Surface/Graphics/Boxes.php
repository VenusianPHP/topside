<?php

namespace Surface\Graphics;

use InvalidArgumentException;
use Surface\Contracts\Graphics\GraphicsException;
use Surface\NutsAndBolts\Affine;

/** The arithmetic on boxes the recorded pictures and the changed-region comparison share. A box is [x0, y0, x1, y1]. */
final class Boxes
{
    /**
     * $matrix after $first, as Affine::multiply() gives it.
     *
     * @throws GraphicsException When a component of the product is not finite.
     */
    public static function product(Affine $matrix, Affine $first): Affine
    {
        try {
            return $matrix->multiply($first);
        } catch (InvalidArgumentException $e) {
            throw GraphicsException::transformsNotFinite($e);
        }
    }

    /**
     * The box that holds $box's four corners once they go through $matrix.
     *
     * @param  array{float, float, float, float}  $box
     * @return array{float, float, float, float}
     */
    public static function through(array $box, Affine $matrix): array
    {
        [$ax, $ay] = $matrix->apply($box[0], $box[1]);
        [$bx, $by] = $matrix->apply($box[2], $box[1]);
        [$cx, $cy] = $matrix->apply($box[2], $box[3]);
        [$dx, $dy] = $matrix->apply($box[0], $box[3]);

        return [min($ax, $bx, $cx, $dx), min($ay, $by, $cy, $dy), max($ax, $bx, $cx, $dx), max($ay, $by, $cy, $dy)];
    }

    /**
     * $box with every side moved out by $by.
     *
     * @param  array{float, float, float, float}  $box
     * @return array{float, float, float, float}
     */
    public static function grown(array $box, float $by): array
    {
        return [$box[0] - $by, $box[1] - $by, $box[2] + $by, $box[3] + $by];
    }

    /**
     * The box that holds both; $a may be null.
     *
     * @param  array{float, float, float, float}|null  $a
     * @param  array{float, float, float, float}  $b
     * @return array{float, float, float, float}
     */
    public static function union(?array $a, array $b): array
    {
        return $a === null ? $b : [min($a[0], $b[0]), min($a[1], $b[1]), max($a[2], $b[2]), max($a[3], $b[3])];
    }

    /**
     * The box as x, y, width, height.
     *
     * @param  array{float, float, float, float}  $box
     * @return array{float, float, float, float}
     */
    public static function rect(array $box): array
    {
        return [$box[0], $box[1], $box[2] - $box[0], $box[3] - $box[1]];
    }
}
