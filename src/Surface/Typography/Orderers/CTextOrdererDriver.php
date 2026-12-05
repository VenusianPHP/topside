<?php

namespace Surface\Typography\Orderers;

use Surface\Contracts\Typography\TextOrderer;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\C\CMemory;

/** 'c': topside's own text orderer over ext-letters' LetterOrdered. */
class CTextOrdererDriver extends TextOrdererDriver
{
    private ?CTextOrderer $orderer = null;

    /** @throws TypographyException When the letters extension is not loaded. */
    public function __construct()
    {
        CMemory::extension();
    }

    public function driver(): string
    {
        return 'c';
    }

    public function orderer(): TextOrderer
    {
        return $this->orderer ??= new CTextOrderer();
    }
}
