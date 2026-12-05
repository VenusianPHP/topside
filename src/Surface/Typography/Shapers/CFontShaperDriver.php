<?php

namespace Surface\Typography\Shapers;

use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\C\CMemory;

/** 'c': OpenType shaping through the letters extension's LetterShaper. */
class CFontShaperDriver extends FontShaperDriver
{
    private ?CFontShaper $shaper = null;

    /** @throws TypographyException When the letters extension is not loaded. */
    public function __construct()
    {
        CMemory::extension();
    }

    public function driver(): string
    {
        return 'c';
    }

    public function shaper(): FontShaper
    {
        return $this->shaper ??= new CFontShaper();
    }
}
