<?php

namespace Venusian\Topside\Tests\Fakes\Panels;

use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshMode;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshesOnCommand;

/** A fake chip that shows what it was sent only when it is told to refresh. */
class FakeRefreshingChip extends FakeChip implements RefreshesOnCommand
{
    /** @var list<RefreshMode> each refresh asked for, in order */
    public array $refreshed = [];

    /** @var list<string> 'send' for each transmitFrom() and 'refresh' for each refresh(), in order */
    public array $events = [];

    public function transmitFrom(int $origin_x, int $origin_y, array $spans, ?int $frame_width = null, ?int $frame_height = null): void
    {
        parent::transmitFrom($origin_x, $origin_y, $spans, $frame_width, $frame_height);
        $this->events[] = 'send';
    }

    public function refresh(RefreshMode $mode = RefreshMode::FULL): void
    {
        $this->refreshed[] = $mode;
        $this->events[] = 'refresh';
    }
}
