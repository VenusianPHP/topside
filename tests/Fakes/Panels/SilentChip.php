<?php

namespace Venusian\Topside\Tests\Fakes\Panels;

use GeneralPurposeIO\Contracts\IntegratedCircuits\DisplayPanel;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;

/** A display chip that sends from memory and does not say its pixel format. */
class SilentChip implements DisplayPanel, TransmitsFromMemory
{
    public bool $transmitted = false;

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
        $this->transmitted = true;
    }

    public function transmitFrom(int $origin_x, int $origin_y, array $spans, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $this->transmitted = true;
    }
}
