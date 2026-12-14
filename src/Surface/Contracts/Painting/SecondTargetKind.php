<?php

namespace Surface\Contracts\Painting;

/**
 * Why a painter opened an offscreen second target.
 */
enum SecondTargetKind: string
{
    case LAYER = 'layer';
    case PATH_CLIP = 'path_clip';
}
