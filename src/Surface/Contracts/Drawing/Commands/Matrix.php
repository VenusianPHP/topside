<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * A 2D affine transform stored in the order xx, yx, xy, yy, x0, y0.
 */
final readonly class Matrix
{
    public function __construct(
        public float $xx,
        public float $yx,
        public float $xy,
        public float $yy,
        public float $x0,
        public float $y0,
    ) {}

    public static function identity(): self
    {
        return new self(1.0, 0.0, 0.0, 1.0, 0.0, 0.0);
    }

    /**
     * This transform applied after the given one: a point goes through `$inner` first.
     */
    public function multiply(self $inner): self
    {
        return new self(
            $this->xx * $inner->xx + $this->xy * $inner->yx,
            $this->yx * $inner->xx + $this->yy * $inner->yx,
            $this->xx * $inner->xy + $this->xy * $inner->yy,
            $this->yx * $inner->xy + $this->yy * $inner->yy,
            $this->xx * $inner->x0 + $this->xy * $inner->y0 + $this->x0,
            $this->yx * $inner->x0 + $this->yy * $inner->y0 + $this->y0,
        );
    }

    /**
     * The inverse transform, or null when this one flattens the plane and has none.
     */
    public function inverse(): ?self
    {
        $determinant = $this->xx * $this->yy - $this->xy * $this->yx;

        if (abs($determinant) < 1e-12) {
            return null;
        }

        $xx = $this->yy / $determinant;
        $yx = -$this->yx / $determinant;
        $xy = -$this->xy / $determinant;
        $yy = $this->xx / $determinant;

        return new self(
            $xx,
            $yx,
            $xy,
            $yy,
            -($xx * $this->x0 + $xy * $this->y0),
            -($yx * $this->x0 + $yy * $this->y0),
        );
    }

    /**
     * @return array{0: float, 1: float}
     */
    public function apply(float $x, float $y): array
    {
        return [
            $this->xx * $x + $this->xy * $y + $this->x0,
            $this->yx * $x + $this->yy * $y + $this->y0,
        ];
    }

    /**
     * Whether a rectangle stays a rectangle under this transform: no rotation other than by a
     * quarter turn, and no skew.
     */
    public function keepsRectsAxisAligned(): bool
    {
        return (abs($this->yx) < 1e-9 && abs($this->xy) < 1e-9)
            || (abs($this->xx) < 1e-9 && abs($this->yy) < 1e-9);
    }
}
