<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use Surface\Painting\PaintingLibraryConnectionBridge;
use Surface\Contracts\Painting\Painter as PainterContract;

class TestPaintingBridge extends PaintingLibraryConnectionBridge
{
    public bool $available = true;

    public function bringOnline(): bool
    {
        if (!$this->available) {
            $this->logFailure('Test painting library is not available.');

            return false;
        }

        if ($this->occupied()) {
            return true;
        }

        return $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        if (!$this->occupied()) {
            return true;
        }

        if ($this->paintersPrepared()) {
            $this->logFailure('Test painting library refused to go offline: a painter still holds a target.');

            return false;
        }

        $this->occupy(false);

        return true;
    }

    public function reset(): void
    {
        foreach ($this->painters as $painter) {
            $painter->release();
        }

        $this->painters = [];
        $this->occupy(false);
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new TestPaintingAPI();
    }

    protected function factoryPainter(string $name): ?PainterContract
    {
        return new TestPainter($name, $this);
    }
}
