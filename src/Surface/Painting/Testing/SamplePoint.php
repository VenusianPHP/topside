<?php

namespace Surface\Painting\Testing;

use Surface\Contracts\Drawing\Commands\BlendMode;

/**
 * A pixel coordinate inside a flat region of a scene and the premultiplied ARGB8888 color expected
 * there.
 */
final readonly class SamplePoint
{
    public function __construct(
        public int $x,
        public int $y,
        public int $expected_argb,
        public ?BlendMode $blend_mode = null,
        public ?int $fallback_argb = null,
    ) {}

    /**
     * Checks whether an actual 0xAARRGGBB pixel matches the expected color within the given
     * per-channel tolerance (1 by default, for premultiplication rounding).
     */
    public function matches(int $actual_argb, bool $use_fallback = false, int $tolerance = 1): bool
    {
        $expected = ($use_fallback && !is_null($this->fallback_argb))
            ? $this->fallback_argb
            : $this->expected_argb;

        for ($shift = 0; $shift <= 24; $shift += 8) {
            $a = ($actual_argb >> $shift) & 0xFF;
            $e = ($expected >> $shift) & 0xFF;

            if (abs($a - $e) > $tolerance) {
                return false;
            }
        }

        return true;
    }
}
