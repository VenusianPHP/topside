<?php

namespace Surface\Contracts\Painting;

use Surface\Contracts\Painting\Exceptions\PaintingException;

/**
 * A painter that hands a caller's message to a drawer of its painting side, outside a frame.
 */
interface TellsDrawers
{
    /**
     * @return string the drawer's answer
     *
     * @throws PaintingException when no drawer has that name, or the painter is inside a frame
     */
    public function tell(string $drawer, string $message): string;
}
