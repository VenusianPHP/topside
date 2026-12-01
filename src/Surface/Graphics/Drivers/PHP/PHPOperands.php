<?php

namespace Surface\Graphics\Drivers\PHP;

use InvalidArgumentException;
use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\NutsAndBolts\GradientPaint;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\SolidPaint;
use Surface\Contracts\NutsAndBolts\StrokeStyle;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Gradient;
use Surface\NutsAndBolts\LinearGradient;
use Surface\NutsAndBolts\RadialGradient;
use Surface\NutsAndBolts\Stroke;

/**
 * The php driver's own operand for one it did not make: each question of the operand's contract is asked once, and
 * the answers are kept in the driver's own class, which cannot change under a recorded call. A value class refuses
 * an answer it cannot hold as it refuses it from anyone, with InvalidArgumentException.
 */
final class PHPOperands
{
    /** @throws InvalidArgumentException When a component is not finite. */
    public static function matrix(Matrix $matrix): Affine
    {
        return new Affine(...$matrix->toArray());
    }

    /**
     * The stroke's reach follows from its other answers by the one rule Stroke states, so it is not asked for.
     *
     * @throws InvalidArgumentException When Stroke refuses an answer.
     */
    public static function stroke(StrokeStyle $stroke): Stroke
    {
        return new Stroke($stroke->width(), $stroke->cap(), $stroke->join(), $stroke->miterLimit(), $stroke->dashes(), $stroke->dashOffset());
    }

    /**
     * @throws GraphicsException When the paint is neither a solid paint nor a gradient of a known kind.
     * @throws InvalidArgumentException When a value class refuses an answer.
     */
    public static function paint(Paint $paint): Color|Gradient
    {
        if ($paint instanceof SolidPaint) {
            return new Color(...$paint->components());
        }
        if (! $paint instanceof GradientPaint) {
            throw new GraphicsException('A paint is a SolidPaint or a GradientPaint, got '.$paint::class.'.');
        }

        $kind = $paint->kind();
        $geometry = $paint->geometry();
        $stops = [];
        foreach ($paint->stops() as [$offset, $red, $green, $blue, $alpha]) {
            $stops[] = [$offset, new Color($red, $green, $blue, $alpha)];
        }

        return match ($kind) {
            'linear' => new LinearGradient(...[...$geometry, $stops, $paint->spread()]),
            'radial' => new RadialGradient(...[...$geometry, $stops, $paint->spread()]),
            default => throw new GraphicsException("A gradient's kind is 'linear' or 'radial', got '{$kind}'."),
        };
    }
}
