<?php

namespace Surface\Contracts\Panels;

use RuntimeException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use GeneralPurposeIO\Contracts\IntegratedCircuits\DisplayPanel;

/** What a panel refuses: a chip it cannot be built on, or a frame it cannot send to its chip. */
class PanelException extends RuntimeException
{
    public static function formatNotStated(DisplayPanel $chip): self
    {
        return new self('The chip ' . $chip::class . ' does not state the pixel format its bytes are in: a panel is built on a chip that implements StatesFormat.');
    }

    public static function memoryNotSent(DisplayPanel $chip): self
    {
        return new self('The chip ' . $chip::class . ' does not send from memory: a panel is built on a chip that implements TransmitsFromMemory.');
    }

    public static function formatDiffers(FormatSpec $chip, FormatSpec $frame): self
    {
        return new self("The chip takes '{$chip->describe()}' and the frame is in '{$frame->describe()}'.");
    }

    public static function sizeDiffers(int $width, int $height, PixelMemory $memory): self
    {
        return new self("The panel is {$width} by {$height} pixels and the frame is {$memory->width} by {$memory->height}.");
    }

    public static function planesNotSent(FormatSpec $format): self
    {
        return new self("The chip takes '{$format->describe()}', which is planes: a panel does not send more than one plane to its chip.");
    }

    public static function strideTooSmall(int $stride, int $needed): self
    {
        return new self("The frame's rows are {$stride} bytes apart and one row of the panel takes {$needed}.");
    }

    /** @param class-string $panel The panel that was asked for. */
    public static function kindDiffers(string $panel, FormatSpec $format): self
    {
        return new self("{$panel} is not for a chip that takes '{$format->describe()}'.");
    }
}
