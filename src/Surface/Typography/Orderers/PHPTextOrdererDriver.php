<?php

namespace Surface\Typography\Orderers;

use Surface\Contracts\Typography\TextOrderer;

/** 'php': topside's pure-PHP text orderer, from Unicode's data in PHPUnicodeTables. */
class PHPTextOrdererDriver extends TextOrdererDriver
{
    private ?PHPTextOrderer $orderer = null;

    public function driver(): string
    {
        return 'php';
    }

    public function orderer(): TextOrderer
    {
        return $this->orderer ??= new PHPTextOrderer();
    }
}
