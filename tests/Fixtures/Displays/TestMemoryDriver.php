<?php

namespace Venusian\Topside\Tests\Fixtures\Displays;

use GeneralPurposeIO\Memory\MemoryDriver;
use GeneralPurposeIO\Contracts\Memory\LendsMemory;
use GeneralPurposeIO\Contracts\Memory\MemoryException;

/**
 * Opens the one memory it is given, by any name but 'missing'.
 */
class TestMemoryDriver extends MemoryDriver
{
    public function __construct(
        public readonly LendsMemory $memory,
    ) {
        parent::__construct();
    }

    protected function open(string|int $device, ?int $size): LendsMemory
    {
        return $device === 'missing' ? throw MemoryException::couldNotOpen($device, 'no card has a connector of that name') : $this->memory;
    }
}
