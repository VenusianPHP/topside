<?php

namespace Venusian\Topside\Tests\Fakes\UI;

use WeakReference;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Toolkits\UI\TKCanvas;

/**
 * A canvas with a pretend native: its pixel size, scale and format are what a test sets, and each memory it is shown is
 * recorded with the rects that changed. A test changes the size with repixeled(), as a toolkit lays the native out at a
 * new size.
 */
class FakeCanvas extends TKCanvas
{
    use FakeNative;

    /** @var array{int, int} */
    public array $pixel_size = [8, 4];

    public float $scale = 1.0;

    public ?FormatSpec $format = null;

    /** @var list<array{WeakReference<PixelMemory>, list<array{int, int, int, int}>}> each memory it was shown, held weakly so a test sees what the canvas itself keeps, with its rects */
    public array $shown_memories = [];

    /** The native is now $width by $height pixels, at $scale pixels to a unit. */
    public function repixeled(int $width, int $height, float $scale = 1.0): void
    {
        $this->pixel_size = [$width, $height];
        $this->scale = $scale;
        $this->nativeResized((int) round($width / $scale), (int) round($height / $scale));
    }

    protected function readPixelSize(): array
    {
        return $this->pixel_size;
    }

    protected function readScale(): float
    {
        return $this->scale;
    }

    protected function readFormat(): FormatSpec
    {
        return $this->format ?? FormatSpec::bgra8Premultiplied();
    }

    protected function applyMemory(PixelMemory $memory, array $rects): void
    {
        $this->record('applyMemory', $memory->address, $rects);
        $this->shown_memories[] = [WeakReference::create($memory), $rects];
    }
}
