<?php

namespace Surface\Contracts\Fonts;

use InvalidArgumentException;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Painting\Shading\DataFormat;

/**
 * Shapes of glyphs in memory a text setting driver owns, as rows a painter uploads. The driver keeps the
 * memory for as long as it holds the page, and writes each shape once, after the ones before it: what a
 * run's records name stays as it is. The page never moves and never grows past its rows.
 */
final class GlyphPage
{
    private int $filled = 0;

    /**
     * @param int $address the first byte of its first row
     * @param int $width elements in a row, as the shader that reads the page expects
     * @param int $rows how many rows the memory holds
     */
    public function __construct(
        public readonly int $address,
        public readonly DataFormat $format,
        public readonly int $width,
        public readonly int $rows,
    ) {}

    public function rowBytes(): int
    {
        return $this->width * $this->format->bytes();
    }

    /**
     * How many elements hold shapes, counted from the first along each row.
     */
    public function filled(): int
    {
        return $this->filled;
    }

    /**
     * Says that shapes now take the first $elements: the driver calls it once they are written.
     */
    public function fill(int $elements): void
    {
        $room = $this->width * $this->rows;

        if (($elements < $this->filled) || ($elements > $room)) {
            throw new InvalidArgumentException("A page of {$room} elements with {$this->filled} filled cannot be filled to {$elements}.");
        }

        $this->filled = $elements;
    }

    /**
     * The bytes of $count rows from $first on.
     */
    public function span(int $first, int $count): MemorySpan
    {
        return new MemorySpan($this->address + ($first * $this->rowBytes()), $count * $this->rowBytes());
    }
}
