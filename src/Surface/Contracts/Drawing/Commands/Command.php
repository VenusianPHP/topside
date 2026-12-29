<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * The opcode of each recorded drawing command, ordered by how often a frame uses it.
 */
enum Command: int
{
    case FILL_RECT = 0;
    case GLYPHS = 1;
    case FILL = 2;
    case STROKE = 3;
    case DRAW_IMAGE = 4;
    case SAVE = 5;
    case RESTORE = 6;
    case TRANSFORM = 7;
    case CLIP_RECT = 8;
    case CLIP_PATH = 9;
    case BEGIN_LAYER = 10;
    case END_LAYER = 11;
    case PAINT = 12;
    case MASK = 13;
    case DRAW_BUFFER = 14;
    case DRAW_WITH = 15;
}
