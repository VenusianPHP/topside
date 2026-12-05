<?php

namespace Surface\Typography\Breakers;

use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\TypographyManager;

/**
 * The line breaker drivers: the library's, registered by its package, and topside's own: 'c', 'php' and 'auto'.
 * typography.breaker names the one in use.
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

    public function createCDriver(): CLineBreakerDriver
    {
        return new CLineBreakerDriver();
    }

    public function createPHPDriver(): PHPLineBreakerDriver
    {
        return new PHPLineBreakerDriver();
    }

    /**
     * 'c' where the letters extension is loaded, else 'php' where ffi is.
     *
     * @throws TypographyException When neither extension is loaded.
     */
    public function createAutoDriver(): LineBreakerDriver
    {
        if (extension_loaded('letters')) {
            return $this->createCDriver();
        }
        if (extension_loaded('ffi')) {
            return $this->createPHPDriver();
        }

        throw new TypographyException('The line breaker needs the letters extension, or ffi for the php driver; neither is loaded.');
    }
}
