<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * A painter that shows its frames on a surface and can be told whether showing waits for the display.
 * A painter that paints into memory shows nothing, and has no sync.
 */
interface SyncsFrames
{
    /**
     * How the painter shows a frame now.
     */
    public function sync(): PresentSync;

    /**
     * Asks for another way.
     *
     * @return bool false, logged, when the painter is not on a surface, or its library or its surface
     *              has not that way; the painter keeps the way it had
     */
    public function setSync(PresentSync $sync): bool;
}
