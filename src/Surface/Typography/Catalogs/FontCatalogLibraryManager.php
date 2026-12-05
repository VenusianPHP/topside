<?php

namespace Surface\Typography\Catalogs;

use Surface\Typography\TypographyManager;

/**
 * The font catalog drivers: the library's, registered by its package, and topside's own. typography.catalog names the
 * one in use.
 */
class FontCatalogLibraryManager extends TypographyManager
{
    protected function role(): string
    {
        return 'catalog';
    }

    protected function key(): string
    {
        return 'typography.catalog';
    }

    public function createCDriver(): CFontCatalogDriver
    {
        return new CFontCatalogDriver($this->vessel->make('config')->get('typography.files', []));
    }

    public function createPHPDriver(): PHPFontCatalogDriver
    {
        return new PHPFontCatalogDriver($this->vessel->make('config')->get('typography.files', []));
    }
}
