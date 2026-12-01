<?php

namespace Surface\Contracts\Engines;

/** What a frame holds when a request is drawn into it. */
enum FrameHolds: string
{
    /** Nothing to keep. The frame is cleared and the lists are drawn. */
    case NOTHING = 'nothing';

    /** Something the lists are drawn over. Nothing is cleared, and every list is drawn. */
    case BACKDROP = 'backdrop';

    /** What the last request drawn into this frame drew, and nothing else since. */
    case LAST_DRAW = 'last-draw';
}
