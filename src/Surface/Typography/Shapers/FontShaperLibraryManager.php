<?php

namespace Surface\Typography\Shapers;

use Surface\Typography\TypographyManager;

/**
 * The font shaper drivers: the library's, registered by its package, and topside's own. typography.shaper names the
 * one in use.
 */
class FontShaperLibraryManager extends TypographyManager
{
    protected function role(): string
    {
        return 'shaper';
    }

    protected function key(): string
    {
        return 'typography.shaper';
    }

    public function createCDriver(): CFontShaperDriver
    {
        return new CFontShaperDriver();
    }

    public function createPHPDriver(): PHPFontShaperDriver
    {
        return new PHPFontShaperDriver();
    }
}
