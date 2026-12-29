<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * The sixteenth drawing command: the painter is handed to a drawer of its painting side, in order
 * with the commands around it. A recording played onto something that is not a DrawerCommands
 * leaves the command out.
 */
interface DrawerCommands
{
    /**
     * @param string $drawer the name a package registered its drawer by, where the painter runs
     * @param string $values the drawer's own block for this frame, packed as the drawer lays it out.
     *        Data too large for a string is named in it by address, on the caller's word that the
     *        memory does not change while a recording holds it.
     */
    public function drawWith(string $drawer, string $values = ''): void;
}
