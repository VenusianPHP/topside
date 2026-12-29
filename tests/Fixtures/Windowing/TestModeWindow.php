<?php

namespace Venusian\Topside\Tests\Fixtures\Windowing;

use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\ChangesWindowMode;

/**
 * A test window whose library can change its mode. It keeps what it was asked, and reports the mode
 * the test says the library is in: a library takes a window to full screen over more than one turn,
 * so what was asked is not what is reported until the test says so.
 */
class TestModeWindow extends TestWindow implements ChangesWindowMode
{
    /** @var list<array{0: WindowMode, 1: Display|null}> every setMode(), in order */
    public array $asked = [];

    /** @var list<array{0: int, 1: int}> every resize(), in order */
    public array $resized = [];

    /** The mode the library says the window is in; null for a library that has not said. */
    public ?WindowMode $reported = null;

    /** Whether the library does what it is asked. */
    public bool $obliges = true;

    public function setMode(WindowMode $mode, ?Display $display = null): bool
    {
        $this->asked[] = [$mode, $display];

        return $this->obliges;
    }

    public function resize(int $width, int $height): bool
    {
        if ($this->mode() !== WindowMode::WINDOWED) {
            return false;
        }

        $this->resized[] = [$width, $height];

        return true;
    }

    protected function readMode(): ?WindowMode
    {
        return $this->reported;
    }
}
