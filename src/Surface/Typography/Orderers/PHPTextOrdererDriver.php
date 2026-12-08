<?php

namespace Surface\Typography\Orderers;

use Surface\Contracts\Typography\TextOrderer;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\PHP\PHPMemory;

/** 'php': topside's pure-PHP text orderer, from Unicode's data in PHPUnicodeTables. */
class PHPTextOrdererDriver extends TextOrdererDriver
{
    private ?PHPTextOrderer $orderer = null;

    /** @throws TypographyException When the ffi extension is not loaded. */
    public function __construct()
    {
        PHPMemory::ffi();
    }

    public function driver(): string
    {
        return 'php';
    }

    public function orderer(): TextOrderer
    {
        return $this->orderer ??= new PHPTextOrderer();
    }
}
