<?php

namespace Surface\NutsAndBolts;

use InvalidArgumentException;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\NutsAndBolts\StrokeJoin;
use Surface\Contracts\NutsAndBolts\StrokeStyle;

/**
 * How a path is stroked: a width, how the ends and the corners look, the miter limit, and a dash pattern. The
 * defaults are SVG's: a width of 1, butt caps, miter joins, a miter limit of 4, and no dashes (a solid line).
 * Shared between recorded calls, so it never changes after it is made.
 */
final readonly class Stroke implements StrokeStyle
{
    /** @var list<float> The lengths of the dashes and gaps, in turn, along the path; empty for a solid line. */
    public array $dashes;

    /**
     * @param  float  $width  The width of the line, 0 or more.
     * @param  float  $miterLimit  How long a miter may be, in half widths, before the join is cut to a bevel; 1 or more.
     * @param  list<float>  $dashes  Dash and gap lengths in turn, each 0 or more; empty for a solid line.
     * @param  float  $dashOffset  How far into the pattern the path starts.
     *
     * @throws InvalidArgumentException When the width, a dash or the offset is not finite, the width or a dash is negative,
     *                                  the miter limit is below 1, or the two make a reach() that is not finite.
     */
    public function __construct(
        public float $width = 1.0,
        public StrokeCap $cap = StrokeCap::BUTT,
        public StrokeJoin $join = StrokeJoin::MITER,
        public float $miterLimit = 4.0,
        array $dashes = [],
        public float $dashOffset = 0.0,
    ) {
        if (! is_finite($width) || $width < 0.0) {
            throw new InvalidArgumentException('A stroke width is a finite number, 0 or more, got '.var_export($width, true).'.');
        }
        if (! is_finite($miterLimit) || $miterLimit < 1.0) {
            throw new InvalidArgumentException('A miter limit is a finite number, 1 or more, got '.var_export($miterLimit, true).'.');
        }
        $lengths = [];
        foreach ($dashes as $dash) {
            $dash = (float) $dash;
            if (! is_finite($dash) || $dash < 0.0) {
                throw new InvalidArgumentException('A dash is a finite number, 0 or more, got '.var_export($dash, true).'.');
            }
            $lengths[] = $dash;
        }
        if (! is_finite($dashOffset)) {
            throw new InvalidArgumentException('A dash offset is a finite number, got '.var_export($dashOffset, true).'.');
        }
        $this->dashes = $lengths;
        if (! is_finite($this->reach())) {
            throw new InvalidArgumentException('A stroke reaches a finite distance past its outline: width '.var_export($width, true).' with miter limit '.var_export($miterLimit, true).' does not.');
        }
    }

    public function width(): float
    {
        return $this->width;
    }

    public function cap(): StrokeCap
    {
        return $this->cap;
    }

    public function join(): StrokeJoin
    {
        return $this->join;
    }

    public function miterLimit(): float
    {
        return $this->miterLimit;
    }

    /** @return list<float> */
    public function dashes(): array
    {
        return $this->dashes;
    }

    public function dashOffset(): float
    {
        return $this->dashOffset;
    }

    /**
     * How far past an outline's box the stroke may draw: half the width, times the miter limit when the join is a
     * miter or the square root of 2 when the cap is square, whichever is longer, and never less than 1 time.
     */
    public function reach(): float
    {
        return $this->width / 2 * max(
            1.0,
            $this->join === StrokeJoin::MITER ? $this->miterLimit : 1.0,
            $this->cap === StrokeCap::SQUARE ? M_SQRT2 : 1.0,
        );
    }
}
