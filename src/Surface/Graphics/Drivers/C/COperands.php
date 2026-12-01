<?php

namespace Surface\Graphics\Drivers\C;

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\NutsAndBolts\GradientSpread;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\NutsAndBolts\StrokeJoin;
use Surface\Contracts\NutsAndBolts\StrokeStyle;
use Surface\Graphics\Drivers\PHP\PHPOperands;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Gradient;
use Surface\NutsAndBolts\Stroke;
use WeakMap;

/**
 * The c driver's own operand for one it did not make. Each question of the operand's contract is asked once, and the
 * answers are handed to the store whole, in one call. A paint, a stroke or a matrix that is one of topside's own
 * values cannot change, so the operand made for it is remembered for as long as the value lives: the same value is
 * the same operand in every call that records it.
 */
final class COperands
{
    /** @var WeakMap<Color|Gradient, CSolidPaint|CGradientPaint> */
    public readonly WeakMap $paints;

    /** @var WeakMap<Stroke, CStrokeStyle> */
    public readonly WeakMap $styles;

    /** @var WeakMap<Affine, CMatrix> */
    public readonly WeakMap $matrices;

    public function __construct()
    {
        $this->paints = new WeakMap();
        $this->styles = new WeakMap();
        $this->matrices = new WeakMap();
    }

    /** @throws GraphicsException When the paint is neither a solid paint nor a gradient of a known kind. */
    public function paint(Paint $paint): CSolidPaint|CGradientPaint
    {
        $own = $paint instanceof Color || $paint instanceof Gradient;
        $value = $own ? $paint : PHPOperands::paint($paint);
        $made = $value instanceof Color
            ? new CSolidPaint(...$value->components())
            : new CGradientPaint(
                $value->kind() === 'linear' ? DRAW_GRADIENT_LINEAR : DRAW_GRADIENT_RADIAL,
                $value->geometry(),
                $value->stops(),
                match ($value->spread()) {
                    GradientSpread::PAD => DRAW_SPREAD_PAD,
                    GradientSpread::REPEAT => DRAW_SPREAD_REPEAT,
                    GradientSpread::REFLECT => DRAW_SPREAD_REFLECT,
                },
            );
        if ($own) {
            $this->paints[$paint] = $made;
        }

        return $made;
    }

    /** The reach the store is given is the one Stroke works out: the rule is topside's. */
    public function stroke(StrokeStyle $stroke): CStrokeStyle
    {
        $own = $stroke instanceof Stroke;
        $value = $own ? $stroke : PHPOperands::stroke($stroke);
        $made = new CStrokeStyle(
            $value->width(),
            match ($value->cap()) {
                StrokeCap::BUTT => DRAW_CAP_BUTT,
                StrokeCap::ROUND => DRAW_CAP_ROUND,
                StrokeCap::SQUARE => DRAW_CAP_SQUARE,
            },
            match ($value->join()) {
                StrokeJoin::MITER => DRAW_JOIN_MITER,
                StrokeJoin::ROUND => DRAW_JOIN_ROUND,
                StrokeJoin::BEVEL => DRAW_JOIN_BEVEL,
            },
            $value->miterLimit(),
            $value->dashes(),
            $value->dashOffset(),
            $value->reach(),
        );
        if ($own) {
            $this->styles[$stroke] = $made;
        }

        return $made;
    }

    public function matrix(Matrix $matrix): CMatrix
    {
        $own = $matrix instanceof Affine;
        $made = new CMatrix(...($own ? $matrix : PHPOperands::matrix($matrix))->toArray());
        if ($own) {
            $this->matrices[$matrix] = $made;
        }

        return $made;
    }
}
