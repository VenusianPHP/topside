<?php

namespace Surface\Contracts\Engines;

/** Whether a frame is to be shown. Whoever asked for a dropped frame keeps what it was showing. */
enum FrameOutcome: string
{
    case DRAWN = 'drawn';
    case DROPPED = 'dropped';
}
