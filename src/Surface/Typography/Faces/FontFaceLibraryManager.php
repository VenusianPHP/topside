<?php

namespace Surface\Typography\Faces;

use Surface\Typography\TypographyManager;

/**
 * The font face drivers: the library's, registered by its package, and topside's own. typography.face names the
 * one in use.
 */
class FontFaceLibraryManager extends TypographyManager
{
    public function createCDriver(): CFontFaceDriver
    {
        return new CFontFaceDriver();
    }

    public function createPHPDriver(): PHPFontFaceDriver
    {
        return new PHPFontFaceDriver();
    }

    protected function role(): string
    {
        return 'face';
    }

    protected function key(): string
    {
        return 'typography.face';
    }
}
