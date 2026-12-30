<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * Whole numbers a painter uploaded for its shaders to read, in rows of elements. A draw binds it as
 * any texture, and the shader fetches from it by element.
 */
interface Data extends Texture
{
    public function format(): DataFormat;
}
