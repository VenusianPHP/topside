<?php

namespace Surface\Displays;

use Voyager\Contracts\Core\FrameworkCore;
use GeneralPurposeIO\Memory\MemoryDriver;
use GeneralPurposeIO\Contracts\Memory\Scanout;
use GeneralPurposeIO\Contracts\Memory\MemoryException;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;

/**
 * A display whose picture is memory mapped into this process. The memory belongs to the driver that
 * opens the display; the surface has it from open() to close().
 */
class MappedDisplay extends Display
{
    private ?Scanout $scanout = null;

    /**
     * @param string|int $name what the driver knows the display by
     * @param float $scale pixels per point
     */
    public function __construct(
        FrameworkCore $app,
        private readonly MemoryDriver $driver,
        string|int $name,
        private readonly float $scale = 1.0,
    ) {
        parent::__construct($app, $name);
    }

    public function opened(): bool
    {
        return !is_null($this->scanout);
    }

    /**
     * Copies the rectangles into the display's memory, unless they were painted there, and has the
     * display show them.
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        if(!$this->opened())
        {
            return false;
        }

        $rectangles = $this->onDisplay($changed);

        // Everything that changed lies outside the display. An empty list would show all of it.
        if($rectangles === [])
        {
            return true;
        }

        $lent = $this->lent();

        if($pixels->address !== $lent->address)
        {
            foreach($rectangles as $rectangle)
            {
                $this->copy($pixels, $lent, $rectangle);
            }
        }

        try
        {
            $this->scanout->present($rectangles);
            $results = true;
        }
        catch(MemoryException $refusal)
        {
            $this->logFailure("Display [{$this->name}] showed nothing: {$refusal->getMessage()}");
            $results = false;
        }

        return $results;
    }

    /**
     * Keeps the display when its pixels are in a format there is a name for.
     */
    protected function connect(): ?string
    {
        try
        {
            $this->driver->connectTo($this->name)->register();
        }
        catch(MemoryException $refusal)
        {
            return rtrim($refusal->getMessage(), '.');
        }

        try
        {
            $scanout = $this->driver->scanout($this->name);
            $unnamed = is_null(PixelFormat::fromFourcc($scanout->fourcc()));
            $results = $unnamed ? sprintf('its pixel format, 0x%08X, is not one a surface can have', $scanout->fourcc()) : null;
        }
        catch(MemoryException $refusal)
        {
            $results = rtrim($refusal->getMessage(), '.');
        }

        if(is_null($results))
        {
            $this->scanout = $scanout;
        }
        else
        {
            $this->driver->disconnect($this->name);
        }

        return $results;
    }

    protected function disconnect(): void
    {
        $this->scanout = null;
        $this->driver->disconnect($this->name);
    }

    protected function measure(): SurfaceGeometry
    {
        return new SurfaceGeometry(
            $this->scanout->width(),
            $this->scanout->height(),
            $this->scale,
            PixelFormat::fromFourcc($this->scanout->fourcc()),
        );
    }

    protected function back(): SurfaceBacking
    {
        return new SurfaceBacking(memory: $this->lent());
    }

    private function lent(): PixelMemory
    {
        return new PixelMemory($this->scanout->region()->address, $this->scanout->pitch());
    }

    /**
     * Copies one rectangle from address to address. Rows end to end in both are copied together.
     *
     * @param array{int, int, int, int} $rectangle
     */
    private function copy(PixelMemory $from, PixelMemory $onto, array $rectangle): void
    {
        if($from->pitch === $onto->pitch)
        {
            foreach($this->runs($rectangle, $from->pitch) as [$offset, $length])
            {
                memcpy($onto->address + $offset, $from->address + $offset, $length);
            }

            return;
        }

        [$x, $y, $width, $height] = $rectangle;
        $rows = $this->measure()->format->block()[1];

        for($row = $y; $row < $y + $height; $row += $rows)
        {
            $line = [$x, $row, $width, min($rows, $y + $height - $row)];
            [[$source, $length]] = $this->runs($line, $from->pitch);
            [[$target]] = $this->runs($line, $onto->pitch);
            memcpy($onto->address + $target, $from->address + $source, $length);
        }
    }
}
