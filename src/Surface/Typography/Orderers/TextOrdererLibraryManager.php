<?php

namespace Surface\Typography\Orderers;

use Surface\Typography\TypographyManager;

/**
 * The text orderer drivers: the library's, registered by its package, and topside's own. typography.orderer names the
 * one in use.
 */
class TextOrdererLibraryManager extends TypographyManager
{
    protected function role(): string
    {
        return 'text orderer';
    }

    protected function key(): string
    {
        return 'typography.orderer';
    }
}
