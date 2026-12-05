<?php

namespace Surface\Typography\Shapers;

use Surface\Contracts\Typography\ShapedRun;
use Surface\NutsAndBolts\ShapedMemory;
use Surface\Typography\Drivers\PHP\PHPShapedBuffer;

/** A shaped run backed directly by a pure-PHP FFI-owned PHPShapedBuffer. */
final class PHPShapedRun implements ShapedRun
{
    public function __construct(
        private readonly int $from,
        private readonly int $to,
        private readonly int $unit,
        private readonly PHPShapedBuffer $buffer,
    ) {}

    public function from(): int
    {
        return $this->from;
    }

    public function to(): int
    {
        return $this->to;
    }

    public function count(): int
    {
        return $this->buffer->count;
    }

    public function memory(): ShapedMemory
    {
        return $this->buffer->memory($this->unit);
    }
}
