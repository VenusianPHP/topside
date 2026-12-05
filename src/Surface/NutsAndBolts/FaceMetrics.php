<?php

namespace Surface\NutsAndBolts;

use Surface\Contracts\Typography\TypographyException;

/** A face's vertical metrics at a size, in drawing units. */
readonly class FaceMetrics
{
    /**
     * @param float $ascent above the baseline
     * @param float $descent below the baseline, positive
     * @param float $lineGap below the descent, before the next line
     *
     * @throws TypographyException When one is not finite.
     */
    public function __construct(
        public float $ascent,
        public float $descent,
        public float $lineGap,
    ) {
        foreach (['ascent' => $ascent, 'descent' => $descent, 'line gap' => $lineGap] as $name => $value) {
            if (! is_finite($value)) {
                throw new TypographyException("A face's {$name} is finite, got {$value}.");
            }
        }
    }
}
