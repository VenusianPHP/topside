<?php

namespace Venusian\Topside\Tests\Fakes\Images;

use Surface\Contracts\NutsAndBolts\Image;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/** An image of a size alone. It answers the memory it was made with, and counts what it was asked and keeps it. */
class FakeImage implements Image
{
    /** @var list<list<mixed>> */
    public array $asked = [];

    public function __construct(
        private readonly int $width = 30,
        private readonly int $height = 20,
        private readonly ?PixelMemory $memory = null,
    ) {}

    public function size(): array
    {
        return [$this->width, $this->height];
    }

    public function pixels(FormatSpec ...$formats): ?PixelMemory
    {
        $this->asked[] = ['pixels', ...$formats];

        return $this->memory;
    }

    public function part(int $x, int $y, int $width, int $height, FormatSpec ...$formats): ?PixelMemory
    {
        $this->asked[] = ['part', $x, $y, $width, $height, ...$formats];

        return $this->memory;
    }
}
