<?php

namespace Surface\Panels;

use Surface\Engines\FrameResponse;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\NutsAndBolts\PixelFormat;
use Surface\Contracts\NutsAndBolts\ScanDirection;
use Surface\Engines\OffscreenSurface;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Panels\PanelException;
use Surface\Contracts\Panels\EmbeddedICPanel;
use Surface\Contracts\NutsAndBolts\StatesFormat;
use GeneralPurposeIO\Contracts\IntegratedCircuits\DisplayPanel;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshesOnCommand;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;

/**
 * A target that is the wire to a display chip. It knows the chip by what the chip says of itself, never by its
 * connection: the chip frames the bytes for its own bus.
 */
abstract class PanelIC implements EmbeddedICPanel
{
    protected readonly DisplayPanel&StatesFormat&TransmitsFromMemory $chip;

    protected readonly FormatSpec $format;

    /** @throws PanelException When the chip does not state its format, does not send from memory, takes planes, or takes a format that is not its kind. */
    public function __construct(DisplayPanel $panel)
    {
        if (! $panel instanceof StatesFormat) {
            throw PanelException::formatNotStated($panel);
        }
        if (! $panel instanceof TransmitsFromMemory) {
            throw PanelException::memoryNotSent($panel);
        }

        $format = $panel->formatSpec();
        if ($format->pixel_format === PixelFormat::PLANAR) {
            throw PanelException::planesNotSent($format);
        }
        if (! $this->kind($format)) {
            throw PanelException::kindDiffers(static::class, $format);
        }

        $this->chip = $panel;
        $this->format = $format;
    }

    /** Whether a chip that takes $format is the kind of chip this panel is for. Every chip is, here; a panel for a kind of chip says which. */
    protected function kind(FormatSpec $format): bool
    {
        return true;
    }

    /** The panel's width and height, scale 1, nothing lent, and the one format the chip takes. */
    public function surface(): DrawingSurface
    {
        return new OffscreenSurface($this->chip->width(), $this->chip->height(), 1.0, [$this->format]);
    }

    /**
     * Sends each changed rect to the chip as spans of the frame's memory: the rect grown to whole bytes of the format
     * and clipped to the panel, one span for each stored row, rows that follow each other as one span. Then refreshes
     * a chip that shows only on command. No pixel is read.
     *
     * @throws PanelException When the frame's format or size is not the chip's, or its rows are closer than a row
     *                        of the panel.
     */
    public function present(FrameResponse $response): void
    {
        $memory = $response->frame->give(PixelMemory::class);
        $width = $this->chip->width();
        $height = $this->chip->height();

        if (! $memory->format->equals($this->format)) {
            throw PanelException::formatDiffers($this->format, $memory->format);
        }
        if ($memory->width !== $width || $memory->height !== $height) {
            throw PanelException::sizeDiffers($width, $height, $memory);
        }

        [$columns, $rows] = $this->format->granularity();
        $needed = $this->format->rowBytes(self::roundUp($width, $columns));
        if ($memory->stride < $needed) {
            throw PanelException::strideTooSmall($memory->stride, $needed);
        }

        $sent = false;
        foreach ($response->changed as [$x, $y, $rect_width, $rect_height]) {
            $left = intdiv(max(0, $x), $columns) * $columns;
            $top = intdiv(max(0, $y), $rows) * $rows;
            $right = min($width, $x + $rect_width);
            $bottom = min($height, $y + $rect_height);
            if ($right <= $left || $bottom <= $top) {
                continue;
            }
            $right = min($width, self::roundUp($right, $columns));
            $bottom = min($height, self::roundUp($bottom, $rows));

            $spans = $this->spans($memory, $left, $top, $right, $bottom, $columns, $rows);
            $this->chip->transmitFrom($left, $top, $spans, $right - $left, $bottom - $top);
            $sent = true;
        }

        if ($sent && $this->chip instanceof RefreshesOnCommand) {
            $this->chip->refresh();
        }
    }

    /**
     * The [address, length] spans of the window, in the order the format stores its rows, adjacent ones merged.
     *
     * @return list<array{int, int}>
     */
    private function spans(PixelMemory $memory, int $left, int $top, int $right, int $bottom, int $columns, int $rows): array
    {
        $offset = $this->format->rowBytes($left);
        $length = $this->format->rowBytes(self::roundUp($right, $columns) - $left);
        $stored = intdiv(self::roundUp($memory->height, $rows), $rows);
        $first = intdiv($top, $rows);
        $last = intdiv(self::roundUp($bottom, $rows), $rows) - 1;
        if ($this->format->scan_direction === ScanDirection::BOTTOM_TO_TOP) {
            [$first, $last] = [$stored - 1 - $last, $stored - 1 - $first];
        }

        $spans = [];
        for ($row = $first; $row <= $last; $row++) {
            $address = $memory->address + $row * $memory->stride + $offset;
            $previous = array_key_last($spans);
            if (! is_null($previous) && $spans[$previous][0] + $spans[$previous][1] === $address) {
                $spans[$previous][1] += $length;
            } else {
                $spans[] = [$address, $length];
            }
        }

        return $spans;
    }

    private static function roundUp(int $value, int $unit): int
    {
        return intdiv($value + $unit - 1, $unit) * $unit;
    }
}
