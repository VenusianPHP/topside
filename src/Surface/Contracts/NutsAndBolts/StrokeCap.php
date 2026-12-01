<?php

namespace Surface\Contracts\NutsAndBolts;

/** How a stroke ends at the open end of a subpath, and at each end of a dash: SVG's stroke-linecap. */
enum StrokeCap: string
{
    /** The stroke stops square at the end point. */
    case BUTT = 'butt';

    /** A half circle, as wide as the stroke, is added past the end point. */
    case ROUND = 'round';

    /** A half square, as wide as the stroke, is added past the end point. */
    case SQUARE = 'square';
}
