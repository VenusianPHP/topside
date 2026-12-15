<?php

namespace Venusian\Topside\Tests\Fixtures\Displays;

use GeneralPurposeIO\Contracts\Memory\Scanout;
use GeneralPurposeIO\Contracts\Memory\MemoryRegion;
use GeneralPurposeIO\Contracts\Memory\MemoryException;

/**
 * A display that is not there: real memory of its size, and a list of what it was told to show.
 */
class TestScanout implements Scanout
{
    /** @var list<list<array{int, int, int, int}>> */
    public array $presented = [];

    public bool $refuses = false;

    private ?int $address;

    public function __construct(
        private readonly int $width,
        private readonly int $height,
        private readonly int $pitch,
        private readonly int $fourcc,
    ) {
        $this->address = posi_mem_alloc($pitch * $height);
        posi_mem_write($this->address, str_repeat("\0", $pitch * $height));
    }

    public function region(): MemoryRegion
    {
        return is_null($this->address) ? throw MemoryException::released('test') : new MemoryRegion($this->address, $this->pitch * $this->height);
    }

    public function release(): void
    {
        if (!is_null($this->address)) {
            posi_mem_free($this->address);
            $this->address = null;
        }
    }

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function pitch(): int
    {
        return $this->pitch;
    }

    public function fourcc(): int
    {
        return $this->fourcc;
    }

    public function present(array $rectangles = []): void
    {
        if ($this->refuses) {
            throw MemoryException::couldNotPresent('test', 'it was unplugged');
        }

        $this->presented[] = $rectangles;
    }

    /**
     * The bytes of one row from pixel column $x on.
     */
    public function row(int $y, int $x, int $pixels, int $bytes): string
    {
        return posi_mem_read($this->region()->address, $pixels * $bytes, $y * $this->pitch + $x * $bytes);
    }
}
