<?php

namespace Surface\Contracts\NutsAndBolts;

/** What a gradient does past its ends: SVG's spreadMethod. */
enum GradientSpread: string
{
    /** The end colors go on. */
    case PAD = 'pad';

    /** The gradient starts over. */
    case REPEAT = 'repeat';

    /** The gradient runs back, then forward again. */
    case REFLECT = 'reflect';
}
