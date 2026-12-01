<?php

namespace Surface\Contracts\Engines;

/** Where a middleware runs, outermost first: its work after the drawing runs in the reverse order. */
enum MiddlewareStage: string
{
    /** Giving the frame in the form that was asked for. */
    case CONVERSION = 'conversion';

    /** Changing the whole frame. */
    case EFFECT = 'effect';

    /** What goes over the drawing. */
    case OVERLAY = 'overlay';

    /** What goes under the drawing. */
    case BACKGROUND = 'background';
}
