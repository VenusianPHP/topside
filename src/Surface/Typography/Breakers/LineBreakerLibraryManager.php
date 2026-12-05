<?php

namespace Surface\Typography\Breakers;

use Surface\Typography\TypographyManager;

/**
 * The line breaker drivers: the library's, registered by its package, and topside's own. typography.breaker names the
 * one in use.
 */
class LineBreakerLibraryManager extends TypographyManager
{
    protected function role(): string
    {
        return 'line breaker';
    }

    protected function key(): string
    {
        return 'typography.breaker';
    }
}
