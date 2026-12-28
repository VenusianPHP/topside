<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * Which triangles of a draw are left out, by the way they face.
 */
enum CullMode: string
{
    /** every triangle is drawn, as it was before culling */
    case NONE = 'none';

    /** triangles that face away from the viewer are left out */
    case BACK = 'back';

    /** triangles that face the viewer are left out */
    case FRONT = 'front';
}
