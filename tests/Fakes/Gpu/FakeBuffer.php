<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Contracts\Gpu\Buffer;

/** A buffer the fake device made. */
class FakeBuffer implements Buffer
{
    public function __construct(protected readonly int $length) {}

    public function length(): int
    {
        return $this->length;
    }

    public function release(): void {}
}
