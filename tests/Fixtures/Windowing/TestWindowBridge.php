<?php

namespace Venusian\Topside\Tests\Fixtures\Windowing;

use Surface\Windowing\WindowingLibraryConnectionBridge;

/**
 * A bridge to a library that is only bookkeeping: it comes online and goes offline when asked, and
 * counts the turns it is committed.
 */
class TestWindowBridge extends WindowingLibraryConnectionBridge
{
    public int $commits = 0;

    public function bringOnline(): bool
    {
        return $this->occupy(true);
    }

    public function getEngine(): string
    {
        return 'test';
    }

    public function takeOffline(): bool
    {
        $results = !$this->windowsProvisioned();

        if($results)
        {
            $this->occupy(false);
        }

        return $results;
    }

    /**
     * Takes the library offline whatever its windows are doing, so no test starts with it online.
     */
    public function reset(): void
    {
        $this->forgetResource();
        $this->occupy(false);
    }

    protected function factoryWindow(string $name): TestWindow
    {
        return new TestWindow($name, $this);
    }

    protected function commitLibrary(float $wait): void
    {
        $this->commits++;
    }

    protected function wireAPILibrary(): void {}
}
