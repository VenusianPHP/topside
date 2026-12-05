<?php

namespace Surface\Contracts\Engines;

/** What a draw list can ask for that not every engine's library has. */
enum Capability: string implements EngineCapability
{
    /** Quadratic segments in a path. */
    case QUADRATIC_SEGMENTS = 'quadratic-segments';

    /** A clip to any path: the clip() call and a group's clip. */
    case CLIP_TO_PATH = 'clip-to-path';

    /** A group drawn as a whole at an opacity below 1. */
    case GROUP_OPACITY = 'group-opacity';

    /** A gradient that repeats or reflects past its ends. */
    case GRADIENT_SPREAD = 'gradient-spread';

    /** Dashes on a stroke. */
    case STROKE_DASHES = 'stroke-dashes';

    /** A miter limit on a stroke's joins. */
    case STROKE_MITER_LIMIT = 'stroke-miter-limit';

    /** Two stops of a gradient at one offset: a hard edge between their colors. */
    case GRADIENT_HARD_STOPS = 'gradient-hard-stops';

    /** A gradient of any number of stops. */
    case GRADIENT_UNLIMITED_STOPS = 'gradient-unlimited-stops';
}
