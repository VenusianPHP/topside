<?php

namespace Surface\NutsAndBolts;

use Surface\Contracts\NutsAndBolts\FillRule;

/**
 * Where one glyph's outline lies, in the form a font file keeps it: points and not segments, y up, $unit of the
 * integers making one em. Each point is two signed integers, x then y, of $coordinateBytes each, $pointStep bytes
 * from one point to the next. Each point has one tag byte: read through $tagBits, it equals $onCurve for a point on
 * the curve, $quadratic for a quadratic control point and $cubic for a cubic one. Each contour's last point number is
 * an unsigned integer of $endBytes. All in the machine's byte order. What a face hands over is lent: it holds until
 * that face is next asked for a glyph and no longer, so a reader copies it before it asks for another. $owner keeps the
 * memory from being freed, not from being written over.
 */
readonly class OutlineMemory
{
    public function __construct(
        public int $points,           // how many points
        public int $contours,         // how many contours
        public int $xy,               // address of the first point
        public int $pointStep,
        public int $coordinateBytes,
        public int $tags,             // address of the first tag
        public int $tagBits,
        public int $onCurve,
        public int $quadratic,
        public int $cubic,
        public int $ends,             // address of the first contour's last point number
        public int $endBytes,
        public int $unit,             // how many of the integers make one em
        public FillRule $rule,
        public object $owner,         // kept so the memory outlives its reader
    ) {}
}
