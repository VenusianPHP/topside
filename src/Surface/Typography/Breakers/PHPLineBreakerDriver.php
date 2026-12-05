<?php

namespace Surface\Typography\Breakers;

use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\PHP\PHPMemory;

/** 'php': topside's pure-PHP line breaker, from Unicode's data, written into memory through the ffi extension. */
class PHPLineBreakerDriver extends LineBreakerDriver
{
    private ?PHPLineBreaker $breaker = null;

    /** @throws TypographyException When the ffi extension is not loaded. */
    public function __construct()
    {
        PHPMemory::ffi();
    }

    public function driver(): string
    {
        return 'php';
    }

    public function breaker(): LineBreaker
    {
        return $this->breaker ??= new PHPLineBreaker();
    }
}
