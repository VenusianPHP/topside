<?php

namespace Surface\Typography\Rasterizers;

use Surface\Contracts\Typography\Rasterizer;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\TypographyManager;

/**
 * The rasterizers, topside's own: 'c' over the letters extension, 'php' over ffi for development, and 'auto', which
 * gives 'c' where the extension is loaded and 'php' where only ffi is. typography.rasterizer names the one in use.
 */
class RasterizerManager extends TypographyManager
{
    public function createCDriver(): CRasterizer
    {
        return new CRasterizer();
    }

    public function createPHPDriver(): PHPRasterizer
    {
        return new PHPRasterizer();
    }

    /** @throws TypographyException When neither extension is loaded. */
    public function createAutoDriver(): Rasterizer
    {
        if (extension_loaded('letters')) {
            return new CRasterizer();
        }
        if (extension_loaded('ffi')) {
            return new PHPRasterizer();
        }

        throw new TypographyException('The rasterizer needs the letters extension, or ffi for the php driver; neither is loaded.');
    }

    protected function role(): string
    {
        return 'rasterizer';
    }

    protected function key(): string
    {
        return 'typography.rasterizer';
    }
}
