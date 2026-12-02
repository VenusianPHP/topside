<?php

namespace Venusian\Topside\Tests\Fakes\Panels;

use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\NutsAndBolts\StatesFormat;
use GeneralPurposeIO\Contracts\IntegratedCircuits\DisplayPanel;

/** A display chip that says its pixel format and takes its bytes as an array only. */
class ArrayOnlyChip implements DisplayPanel, StatesFormat
{
    /** @var list<list<int>> each array it was handed, in order */
    public array $transmitted = [];

    public function __construct(public FormatSpec $format) {}

    public function formatSpec(): FormatSpec
    {
        return $this->format;
    }

    public function width(): int
    {
        return 8;
    }

    public function height(): int
    {
        return 8;
    }

    public function transmit(int $origin_x, int $origin_y, array $raw_data, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $this->transmitted[] = $raw_data;
    }
}
