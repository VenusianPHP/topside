<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * What a draw does with the target's stencil, which is 8 bits and 0 wherever nothing is marked.
 */
enum StencilMode: string
{
    /** the stencil is neither tested nor written */
    case NONE = 'none';

    /**
     * Marks a path's fan for the non-zero rule: always passes, writes no colour, adds 1 with wrapping
     * where a triangle faces forward and takes 1 with wrapping where it faces back. No face is culled.
     */
    case NON_ZERO = 'non-zero';

    /** marks a path's fan for the even-odd rule: always passes, writes no colour, inverts every bit */
    case EVEN_ODD = 'even-odd';

    /** draws only where the stencil is not 0, and sets it back to 0 where it draws */
    case COVER = 'cover';
}
