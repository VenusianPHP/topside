<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * What a target of a caller's own holds: its size in pixels, a format for each colour a draw
 * writes into it, whether it has depth, whether that depth is read as a texture afterwards, and
 * its samples.
 *
 * A fragment shader's output at location N is written to colour N. A target with more than one
 * colour, or with depth that is read, has one sample.
 */
final readonly class TargetShape
{
    /**
     * @param list<TextureFormat> $colors one for each colour the target holds
     * @param int $samples 1 or 4
     */
    public function __construct(
        public int $width,
        public int $height,
        public array $colors = [TextureFormat::BGRA_8],
        public bool $depth = false,
        public bool $reads_depth = false,
        public int $samples = 4,
    ) {}
}
