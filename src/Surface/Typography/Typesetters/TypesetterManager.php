<?php

namespace Surface\Typography\Typesetters;

use Surface\Contracts\NutsAndBolts\PathMaker;
use Surface\Contracts\Typography\Typesetter;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\TypographyManager;

/**
 * The typesetters, topside's own: 'c' over the letters extension, 'php' over ffi for development, and 'auto', which
 * gives 'c' where the extension is loaded and 'php' where only ffi is. typography.typesetter names the one in use.
 */
class TypesetterManager extends TypographyManager
{
    /**
     * The typesetter in the extension's C, with the rasterizer typography.rasterizer names.
     *
     * @throws TypographyException When the letters extension is not loaded.
     */
    public function createCDriver(): CTypesetter
    {
        return new CTypesetter($this->vessel->make('typography.rasterizers')->driver(), (int) config('typography.masks', 8 * 1024 * 1024));
    }

    /**
     * The typesetter in PHP, drawing a run's outline into a path the bound PathMaker gives and asking the rasterizer
     * typography.rasterizer names for its coverage.
     *
     * @throws TypographyException When no PathMaker is bound, or the ffi extension is not loaded.
     */
    public function createPHPDriver(): PHPTypesetter
    {
        if (! $this->vessel->has(PathMaker::class)) {
            throw new TypographyException('The php typesetter draws outlines into a path the '.PathMaker::class.' contract gives, and none is bound.');
        }

        return new PHPTypesetter(
            $this->vessel->make(PathMaker::class),
            $this->vessel->make('typography.rasterizers')->driver(),
            (int) config('typography.masks', 8 * 1024 * 1024),
        );
    }

    /** @throws TypographyException When neither extension is loaded. */
    public function createAutoDriver(): Typesetter
    {
        if (extension_loaded('letters')) {
            return $this->createCDriver();
        }
        if (extension_loaded('ffi')) {
            return $this->createPHPDriver();
        }

        throw new TypographyException('The typesetter needs the letters extension, or ffi for the php driver; neither is loaded.');
    }

    protected function role(): string
    {
        return 'typesetter';
    }

    protected function key(): string
    {
        return 'typography.typesetter';
    }
}
