<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * Whether a frame a painter shows on a surface waits for the display.
 */
enum PresentSync: string
{
    /** A shown frame waits for the display's next refresh. It does not tear. */
    case SYNCED = 'synced';

    /** A frame is shown at once. It may tear. */
    case IMMEDIATE = 'immediate';

    /** A frame does not tear, and the newest takes the place of one still waiting to be shown. */
    case LATEST = 'latest';
}
