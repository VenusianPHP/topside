<?php

namespace Surface\Typography\Breakers;

use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\C\CMemory;

/** 'c': topside's own line breaker over ext-letters' LetterLineBreaker. */
class CLineBreakerDriver extends LineBreakerDriver
{
    private ?CLineBreaker $breaker = null;

    /** @throws TypographyException When the letters extension is not loaded. */
    public function __construct()
    {
        CMemory::extension();
    }

    public function driver(): string
    {
        return 'c';
    }

    public function breaker(): LineBreaker
    {
        return $this->breaker ??= new CLineBreaker();
    }
}
