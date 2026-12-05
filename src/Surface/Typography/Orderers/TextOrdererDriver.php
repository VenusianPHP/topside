<?php

namespace Surface\Typography\Orderers;

use Surface\Contracts\Typography\TextOrderer;

/**
 * A text orderer driver: a name and the orderer it gives. A package that orders mixed directions registers one on
 * the orderers manager, app('typography.orderers')->extend().
 */
abstract class TextOrdererDriver
{
    /** The name it is registered under. */
    abstract public function driver(): string;

    /** Its text orderer: one for each driver, made on first use. */
    abstract public function orderer(): TextOrderer;
}
