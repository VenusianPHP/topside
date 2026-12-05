<?php

namespace Surface\Typography\Shapers;

use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\PHP\PHPMemory;

/** 'php': OpenType shaping in PHP as the 'c' driver shapes, its runs written into memory through the ffi extension. */
class PHPFontShaperDriver extends FontShaperDriver
{
    private ?PHPFontShaper $shaper = null;

    /** @throws TypographyException When the ffi extension is not loaded. */
    public function __construct()
    {
        PHPMemory::ffi();
    }

    public function driver(): string
    {
        return 'php';
    }

    public function shaper(): FontShaper
    {
        return $this->shaper ??= new PHPFontShaper();
    }
}
