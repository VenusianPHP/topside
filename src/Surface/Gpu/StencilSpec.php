<?php

namespace Surface\Gpu;

use InvalidArgumentException;
use Surface\Contracts\Gpu\CompareFunction;

/**
 * A pipeline's stencil: one comparison, a read mask and a write mask for both faces, and each face's operations. The
 * front face is the one wound counter-clockwise as seen on the target with its first row at the top. The reference is
 * the pass's.
 */
readonly class StencilSpec
{
    /** @throws InvalidArgumentException When a mask is outside 0 to 255. */
    public function __construct(
        public CompareFunction $compare,
        public int $readMask = 0xFF,
        public int $writeMask = 0xFF,
        public StencilFace $front = new StencilFace(),
        public StencilFace $back = new StencilFace(),
    ) {
        if ($readMask < 0 || $readMask > 0xFF || $writeMask < 0 || $writeMask > 0xFF) {
            throw new InvalidArgumentException("A stencil mask is 0 to 255, got {$readMask} and {$writeMask}.");
        }
    }
}
