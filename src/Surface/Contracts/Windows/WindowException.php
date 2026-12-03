<?php

namespace Surface\Contracts\Windows;

use RuntimeException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/** What the staged windows refuse: no stager named, and a frame a window cannot show. */
class WindowException extends RuntimeException
{
    /** @param list<string> $registered */
    public static function noStagerNamed(array $registered): self
    {
        return new self('No stager is named in windows.default. Registered: '.(implode(', ', $registered) ?: 'none').'.');
    }

    /** @param list<FormatSpec> $shown */
    public static function formatNotShown(FormatSpec $frame, array $shown): self
    {
        if ($shown === []) {
            return new self("The frame is in '{$frame->describe()}' and the window shows no pixel memory.");
        }

        return new self("The frame is in '{$frame->describe()}' and the window shows: ".implode('; ', array_map(static fn (FormatSpec $format): string => "'{$format->describe()}'", $shown)).'.');
    }

    public static function sizeDiffers(int $width, int $height, PixelMemory $memory): self
    {
        return new self("The window is {$width} by {$height} pixels and the frame is {$memory->width} by {$memory->height}.");
    }

    public static function closed(string $title): self
    {
        return new self("The window '{$title}' is closed.");
    }
}
