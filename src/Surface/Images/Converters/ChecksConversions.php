<?php

namespace Surface\Images\Converters;

use Surface\Contracts\Images\ImageException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/** What every converter refuses the same way: a pair of formats, memory that cannot be what it says, a rect. */
trait ChecksConversions
{
    abstract public function converts(FormatSpec $from, FormatSpec $to): bool;

    /** @throws ImageException When one of the three is refused. */
    private function checkConversion(PixelMemory $from, FormatSpec $to, int $x, int $y, int $width, int $height): void
    {
        if (! $this->converts($from->format, $to)) {
            throw ImageException::pairNotConverted($from->format, $to);
        }
        if ($from->address === 0 || $from->stride < $from->width * 4) {
            throw ImageException::notMemory($from);
        }
        if ($x < 0 || $y < 0 || $width < 1 || $height < 1 || $x > $from->width - $width || $y > $from->height - $height) {
            throw ImageException::partOutside($x, $y, $width, $height, $from->width, $from->height);
        }
    }
}
