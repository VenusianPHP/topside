<?php

namespace Surface\Contracts\Drawing;

use Surface\Contracts\Drawing\Commands\Rect;

/**
 * Implemented by a host whose library puts pixel memory on its window or widget. A host that does not
 * implement it shows a surface only through the graphics API whoever draws brings to its handle.
 */
interface OutputsPixels
{
    /**
     * Has the library put the pixels on the window or widget. Memory the host lent, painted in place,
     * is shown; any other memory is taken in first. The library has stopped reading it when this returns.
     *
     * @param Rect ...$changed the rectangles, in pixels, to show; none is all of them
     * @return bool false when the library showed nothing
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool;
}
