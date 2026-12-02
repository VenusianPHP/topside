<?php

namespace Surface\Contracts\Toolkits;

use RuntimeException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/** What a canvas refuses to show: a frame in another format than the toolkit shows, or one of another size than the canvas. */
class CanvasException extends RuntimeException
{
    public static function formatDiffers(FormatSpec $shown, FormatSpec $frame): self
    {
        return new self("The canvas shows '{$shown->describe()}' and the frame is in '{$frame->describe()}'.");
    }

    public static function sizeDiffers(int $width, int $height, PixelMemory $memory): self
    {
        return new self("The canvas is {$width} by {$height} pixels and the frame is {$memory->width} by {$memory->height}.");
    }
}
