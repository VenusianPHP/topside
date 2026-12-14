<?php

namespace Surface\Contracts\Painting;

/**
 * Where a routed painter executes its frames.
 */
enum PaintingRoute: string
{
    case THREAD = 'thread';
    case PROCESS = 'process';
    case INLINE = 'inline';
}
