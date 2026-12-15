<?php

namespace Venusian\Topside\Tests\Fixtures\Displays;

use GeneralPurposeIO\Contracts\IntegratedCircuits\Switchable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\PanelLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\StatesLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;
use GeneralPurposeIO\Contracts\IntegratedCircuits\WindowAddressable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;

/**
 * A panel on no bus, which keeps where each send went and what it was made of.
 */
class TestPanel implements StatesLayout, Switchable, TransmitsFromMemory, WindowAddressable
{
    /** @var list<array{window: array{int, int, int, int}, spans: list<array{int, int}>}> */
    public array $sent = [];

    /** @var list<bool> */
    public array $switched = [];

    public bool $refuses = false;

    public function __construct(
        private readonly int $width = 8,
        private readonly int $height = 16,
        private readonly PanelLayout $layout = PanelLayout::RGB565_HIGH_BYTE_FIRST,
    ) {}


    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function layout(): PanelLayout
    {
        return $this->layout;
    }

    public function setDisplay(bool $on): void
    {
        $this->switched[] = $on;
    }

    public function transmit(int $origin_x, int $origin_y, array $raw_data, ?int $frame_width = null, ?int $frame_height = null): void
    {
        throw new CircuitException('This panel is sent pixels from memory only.');
    }

    public function transmitFrom(int $origin_x, int $origin_y, array $spans, ?int $frame_width = null, ?int $frame_height = null): void
    {
        if ($this->refuses) {
            throw new CircuitException('the bus stopped answering');
        }

        $this->sent[] = ['window' => [$origin_x, $origin_y, $frame_width, $frame_height], 'spans' => $spans];
    }
}
