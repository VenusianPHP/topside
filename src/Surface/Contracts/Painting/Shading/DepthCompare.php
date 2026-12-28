<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * How a draw's depth is compared with the depth the target holds where it draws. A draw passes
 * where the comparison is true.
 */
enum DepthCompare: string
{
    /** depth is not tested: the draw passes everywhere, as every draw did before depth */
    case ALWAYS = 'always';

    case NEVER = 'never';

    /** passes where the draw is nearer than what is there */
    case LESS = 'less';

    case LESS_OR_EQUAL = 'less-or-equal';

    case EQUAL = 'equal';

    case NOT_EQUAL = 'not-equal';

    case GREATER_OR_EQUAL = 'greater-or-equal';

    /** passes where the draw is farther than what is there */
    case GREATER = 'greater';
}
