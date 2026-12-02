<?php

namespace Venusian\Topside\Tests\Fakes\Windows;

use WeakReference;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Windows\StagedWindow;

/**
 * A staged window with a pretend library: its size, pixel size, scale and formats are what a test sets, and each memory
 * it is shown is recorded with the rects that changed. A test changes its pixels with repixeled(), as a library says the
 * window was resized or moved to another screen, and ends it with libraryClosed(), as a library says the window is gone.
 */
class FakeStagedWindow extends StagedWindow
{
    /** @var array{int, int} */
    public array $pixel_size;

    public float $scale = 1.0;

    /** @var list<FormatSpec> */
    public array $formats;

    public bool $visible = false;

    /** @var list<array{WeakReference<PixelMemory>, list<array{int, int, int, int}>}> each memory it was shown, held weakly so a test sees what the window itself keeps, with its rects */
    public array $shown_memories = [];

    public function __construct(
        private string $title,
        private int $width,
        private int $height,
    ) {
        $this->pixel_size = [$width, $height];
        $this->formats = [FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Premultiplied()];
    }

    /** The library says the window is now $width by $height pixels, at $scale pixels to a unit. */
    public function repixeled(int $width, int $height, float $scale = 1.0): void
    {
        $this->pixel_size = [$width, $height];
        $this->scale = $scale;
        $this->width = (int) round($width / $scale);
        $this->height = (int) round($height / $scale);
        $this->sizeChanged();
    }

    /** The library says the window is gone. */
    public function libraryClosed(): void
    {
        $this->closed();
    }

    public function title(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function size(): array
    {
        return [$this->width, $this->height];
    }

    public function resize(int $width, int $height): static
    {
        $this->repixeled((int) round($width * $this->scale), (int) round($height * $this->scale), $this->scale);

        return $this;
    }

    public function show(): static
    {
        $this->visible = true;

        return $this;
    }

    public function hide(): static
    {
        $this->visible = false;

        return $this;
    }

    public function close(): void
    {
        $this->visible = false;
        $this->closed();
    }

    protected function readPixelSize(): array
    {
        return $this->pixel_size;
    }

    protected function readScale(): float
    {
        return $this->scale;
    }

    protected function readFormats(): array
    {
        return $this->formats;
    }

    protected function applyMemory(PixelMemory $memory, array $rects): void
    {
        $this->shown_memories[] = [WeakReference::create($memory), $rects];
    }
}
