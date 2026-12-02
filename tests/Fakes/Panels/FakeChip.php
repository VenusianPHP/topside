<?php

namespace Venusian\Topside\Tests\Fakes\Panels;

use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\NutsAndBolts\StatesFormat;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;

/** A display chip that shows nothing. It records each transmitFrom() it is given. */
class FakeChip implements TransmitsFromMemory, StatesFormat
{
    /** @var list<array{origin_x: int, origin_y: int, spans: list<array{int, int}>, frame_width: ?int, frame_height: ?int}> */
    public array $sent = [];

    /** How many times transmit() was called: a panel never uses it for a frame. */
    public int $transmitted = 0;

    public function __construct(
        public FormatSpec $format,
        public int $width = 8,
        public int $height = 8,
    ) {}

    public function formatSpec(): FormatSpec
    {
        return $this->format;
    }

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function transmit(int $origin_x, int $origin_y, array $raw_data, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $this->transmitted++;
    }

    public function transmitFrom(int $origin_x, int $origin_y, array $spans, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $this->sent[] = ['origin_x' => $origin_x, 'origin_y' => $origin_y, 'spans' => $spans, 'frame_width' => $frame_width, 'frame_height' => $frame_height];
    }
}
