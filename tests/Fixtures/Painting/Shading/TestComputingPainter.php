<?php

namespace Venusian\Topside\Tests\Fixtures\Painting\Shading;

use Surface\Contracts\Drawing\MemorySpan;
use Surface\Painting\Shading\ShaderCompute;
use Surface\Painting\Shading\ComputingPainter;

/**
 * A test painter whose library computes: it does what it is asked when $working is false, and has a
 * read under way for as long as it is true.
 */
class TestComputingPainter extends ComputingPainter
{
    use KeepsHooks;

    /** @var array{bytes: int, groups: array{0: int, 1: int, 2: int}} */
    public array $compute_limits = ['bytes' => 0, 'groups' => [0, 0, 0]];

    public bool $working = true;

    public bool $fails = false;

    protected function computeLimits(): array
    {
        return $this->compute_limits;
    }

    protected function makeComputeBuffer(int $bytes, string|MemorySpan|null $from): mixed
    {
        $this->calls[] = ['hook' => 'makeComputeBuffer', 'bytes' => $bytes, 'from' => $from];

        return (object) ['buffer' => ++$this->made];
    }

    protected function freeComputeBuffer(mixed $native): void
    {
        $this->calls[] = ['hook' => 'freeComputeBuffer', 'native' => $native];
    }

    protected function writeComputeBuffer(mixed $native, string|MemorySpan $from, int $first): bool
    {
        $this->calls[] = ['hook' => 'writeComputeBuffer', 'native' => $native, 'from' => $from, 'first' => $first];

        return true;
    }

    protected function runCompute(ShaderCompute $compute): bool
    {
        $this->calls[] = ['hook' => 'runCompute', 'compute' => $compute];

        return true;
    }

    protected function startRead(mixed $native, int $bytes, mixed $lent): mixed
    {
        $this->calls[] = ['hook' => 'startRead', 'native' => $native, 'bytes' => $bytes, 'lent' => $lent];

        return $lent ?? (object) ['read' => ++$this->made, 'bytes' => $bytes];
    }

    protected function endRead(mixed $read, bool $waits): MemorySpan|false|null
    {
        return match (true) {
            $this->working && !$waits => null,
            $this->fails => false,
            default => new MemorySpan($read->read * 4096, $read->bytes),
        };
    }

    protected function freeRead(mixed $read): void
    {
        $this->calls[] = ['hook' => 'freeRead', 'read' => $read];
    }
}
