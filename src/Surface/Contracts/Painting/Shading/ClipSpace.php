<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * The space a painter's library clips in, for a caller whose shader does its own transform. x runs
 * from -1 at the left to 1 at the right in every library.
 *
 * y_down is for every shader. depth_from_zero is for a shader written by hand in the library's own
 * language: a portable shader writes depth from 0 at the near plane to 1 at the far whatever this
 * says, and the compiler that writes it in another language maps that onto the library's space.
 */
final readonly class ClipSpace
{
    /**
     * @param bool $y_down true where y runs from -1 at the top to 1 at the bottom; false where 1 is the top
     * @param bool $depth_from_zero true where depth runs from 0 at the near plane to 1 at the far; false
     *                              where it runs from -1 to 1
     */
    public function __construct(
        public bool $y_down,
        public bool $depth_from_zero,
    ) {}
}
