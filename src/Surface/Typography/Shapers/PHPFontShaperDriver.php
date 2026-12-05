<?php

namespace Surface\Typography\Shapers;

use Surface\Contracts\Typography\FontShaper;

/** 'php': pure-PHP OpenType shaping with zero C extension dependencies. */
class PHPFontShaperDriver extends FontShaperDriver
{
    private ?PHPFontShaper $shaper = null;

    public function driver(): string
    {
        return 'php';
    }

    public function shaper(): FontShaper
    {
        return $this->shaper ??= new PHPFontShaper();
    }
}
