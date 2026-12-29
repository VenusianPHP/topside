<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * What a recording keeps of one drawWith(): the drawer's name and its block for the frame.
 */
final readonly class DrawerCall
{
    public function __construct(
        public string $drawer,
        public string $values = '',
    ) {}
}
