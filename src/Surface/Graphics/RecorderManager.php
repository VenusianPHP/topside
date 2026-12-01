<?php

namespace Surface\Graphics;

use ReflectionException;
use RuntimeException;
use Surface\Graphics\Recorders\CDrawListRecorder;
use Surface\Graphics\Recorders\DrawListRecorder;
use Surface\Graphics\Recorders\PHPDrawListRecorder;
use Voyager\NutsAndBolts\Manager;

class RecorderManager extends Manager
{
    public function createCDriver(): CDrawListRecorder
    {
        if(extension_loaded('drawlist'))
        {
            return new CDrawListRecorder();
        }

        throw new RuntimeException("Missing drawlist extension. Install with pie install php-io-extensions/drawlist");
    }

    public function createPHPDriver(): PHPDrawListRecorder
    {
        if(extension_loaded('ffi'))
        {
            return new PHPDrawListRecorder();
        }

        throw new RuntimeException("Missing ffi extension. PHP Recording driver requires it.");
    }

    public function createAutoDriver(): DrawListRecorder
    {
        if(extension_loaded('drawlist'))
        {
            return new CDrawListRecorder();
        }

        if(extension_loaded('ffi'))
        {
            return new PHPDrawListRecorder();
        }

        throw new RuntimeException("Missing extensions required for Recording drawing commands.");
    }

    /**
     * @throws ReflectionException
     */
    public function getDefaultDriver(): string
    {
        return config('graphics.recorder', 'auto');
    }
}