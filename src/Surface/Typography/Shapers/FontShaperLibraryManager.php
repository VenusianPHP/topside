<?php

namespace Surface\Typography\Shapers;

use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\TypographyManager;

/**
 * The font shaper drivers: the library's, registered by its package, and topside's own: 'c', 'php' and 'auto'.
 * typography.shaper names the one in use.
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

    /**
     * 'c' where the letters extension is loaded, else 'php' where ffi is.
     *
     * @throws TypographyException When neither extension is loaded.
     */
    public function createAutoDriver(): FontShaperDriver
    {
        if (extension_loaded('letters')) {
            return $this->createCDriver();
        }
        if (extension_loaded('ffi')) {
            return $this->createPHPDriver();
        }

        throw new TypographyException('The shaper needs the letters extension, or ffi for the php driver; neither is loaded.');
    }
}
