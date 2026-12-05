<?php

namespace Surface\Typography\Orderers;

use Surface\Typography\TypographyManager;

/**
 * The text orderer drivers: the library's, registered by its package, and topside's own: 'c', 'php' and 'auto'.
 * typography.orderer names the one in use.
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

    public function createCDriver(): CTextOrdererDriver
    {
        return new CTextOrdererDriver();
    }

    public function createPHPDriver(): PHPTextOrdererDriver
    {
        return new PHPTextOrdererDriver();
    }

    /** 'c' where the letters extension is loaded, else 'php', which needs no extension. */
    public function createAutoDriver(): TextOrdererDriver
    {
        return extension_loaded('letters') ? $this->createCDriver() : $this->createPHPDriver();
    }
}
