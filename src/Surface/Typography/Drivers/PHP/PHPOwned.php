<?php

namespace Surface\Typography\Drivers\PHP;

use FFI\CData;

/** What keeps memory a php driver allocated through FFI alive: an owner of the memory it hands out. */
final readonly class PHPOwned
{
    /** @param list<CData> $memory */
    public function __construct(public CData|array $memory) {}
}
