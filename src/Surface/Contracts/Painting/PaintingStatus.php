<?php

namespace Surface\Contracts\Painting;

/**
 * The lifecycle state of a painter's target.
 */
enum PaintingStatus: string
{
    case UNPREPARED = 'unprepared';
    case READY = 'ready';
    case PAINTING = 'painting';
}
