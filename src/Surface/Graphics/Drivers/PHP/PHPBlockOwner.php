<?php

namespace Surface\Graphics\Drivers\PHP;

use FFI\CData;

/**
 * Keeps a block's memory for as long as it is held. A PathMemory carries it, and it gives nothing out: the memory is
 * reached by the addresses beside it.
 */
final readonly class PHPBlockOwner
{
    public function __construct(private CData $kinds, private CData $numbers) {}
}
