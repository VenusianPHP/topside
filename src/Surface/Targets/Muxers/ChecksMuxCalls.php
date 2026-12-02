<?php

namespace Surface\Targets\Muxers;

use Surface\Contracts\Targets\MuxException;
use Surface\Engines\PixelMemory;

/** What every muxer refuses the same way: sizes, rects and points. */
trait ChecksMuxCalls
{
    /** @throws MuxException When the width or the height is under one pixel. */
    private function checkSize(int $width, int $height): void
    {
        if ($width < 1 || $height < 1) {
            throw MuxException::sizeUnderOnePixel($width, $height);
        }
    }

    /**
     * Each rect holds at least one pixel and lies inside $image. The comparisons take no sum of the caller's
     * numbers, so no number overflows them.
     *
     * @param list<array{int, int, int, int}> $rects x, y, width, height
     *
     * @throws MuxException When a rect is empty or lies outside the image.
     */
    private function checkRects(array $rects, PixelMemory $image): void
    {
        foreach ($rects as $rect) {
            [$x, $y, $width, $height] = $rect;
            if ($x < 0 || $y < 0 || $width < 1 || $height < 1 || $x > $image->width - $width || $y > $image->height - $height) {
                throw MuxException::rectOutside($rect, $image->width, $image->height);
            }
        }
    }

    /** @throws MuxException When the point is outside $image. */
    private function checkPoint(PixelMemory $image, int $x, int $y): void
    {
        if ($x < 0 || $y < 0 || $x >= $image->width || $y >= $image->height) {
            throw MuxException::pointOutside($x, $y, $image->width, $image->height);
        }
    }
}
