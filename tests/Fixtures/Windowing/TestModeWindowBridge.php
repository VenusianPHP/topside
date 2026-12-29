<?php

namespace Venusian\Topside\Tests\Fixtures\Windowing;

use Surface\Contracts\Windowing\Display;
use Surface\Contracts\Windowing\NativeWindow;
use Surface\Contracts\Windowing\ListsDisplays;

/**
 * A test bridge whose library lists two displays and makes windows that can change their mode.
 */
class TestModeWindowBridge extends TestWindowBridge implements ListsDisplays
{
    public function displays(): array
    {
        return [
            new Display('main', 'Built-in', 0, 0, 1512, 982, 2.0, 120.0),
            new Display('side', 'Studio', 1512, 0, 2560, 1440, 1.0, 60.0),
        ];
    }

    public function displayOf(NativeWindow $window): ?Display
    {
        return $this->displays()[0];
    }

    protected function factoryWindow(string $name): TestWindow
    {
        return new TestModeWindow($name, $this);
    }
}
