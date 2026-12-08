<?php

namespace Surface\Typography\Orderers;

use Surface\Contracts\Typography\TypographyException;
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

    /**
     * 'c' where the letters extension is loaded, else 'php' where ffi is.
     *
     * @throws TypographyException When neither extension is loaded.
     */
    public function createAutoDriver(): TextOrdererDriver
    {
        if (extension_loaded('letters')) {
            return $this->createCDriver();
        }
        if (extension_loaded('ffi')) {
            return $this->createPHPDriver();
        }

        throw new TypographyException('The text orderer needs the letters extension, or ffi for the php driver; neither is loaded.');
    }
}
