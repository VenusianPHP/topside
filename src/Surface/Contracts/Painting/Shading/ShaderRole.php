<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * The jobs the drawing commands need a shader for. A shader that fills one is handed the inputs
 * that role is given; a shader with no role is drawn by its owner, with inputs of its own.
 */
enum ShaderRole: string
{
    /** writes no colour: marks what a path covers */
    case COVERAGE = 'coverage';

    case SOLID = 'solid';

    case LINEAR_GRADIENT = 'linear-gradient';

    case RADIAL_GRADIENT = 'radial-gradient';

    case IMAGE = 'image';

    /** a source shown through an image's alpha */
    case MASK = 'mask';
}
