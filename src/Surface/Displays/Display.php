<?php

namespace Surface\Displays;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceHost;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;

/**
 * A display with no window system, and the host of the drawing surface that fills it. This class keeps
 * the surface: queued before the display opens, attached while it is open, queued again after. A kind of
 * display says how it opens and how pixels reach it. It fixes its size and format, so the surface never
 * changes shape while attached.
 */
abstract class Display implements SurfaceHost, OutputsPixels
{
    private ?DrawingSurface $surface = null;

    public function __construct(
        private readonly FrameworkCore $app,
        public readonly string|int $name,
    ) {}

    /**
     * Whether the display is open.
     */
    abstract public function opened(): bool;

    /**
     * Opens the display.
     *
     * @return string|null why not, with nothing left open, or null when it is open
     */
    abstract protected function connect(): ?string;

    /**
     * Gives the display back, once its surface is detached.
     */
    abstract protected function disconnect(): void;

    /**
     * The open display's size, scale and format.
     */
    abstract protected function measure(): SurfaceGeometry;

    /**
     * What the open display gives its surface to draw through.
     */
    abstract protected function back(): SurfaceBacking;

    public function queueSurface(DrawingSurface $surface): static
    {
        if($this->opened())
        {
            $this->logFailure("Display [{$this->name}] did not queue a surface: it is open.");
        }
        elseif(!$surface->claim($this))
        {
            $this->logFailure("Display [{$this->name}] did not queue a surface: another host has it.");
        }
        elseif($surface !== $this->surface)
        {
            $this->surface?->release($this);
            $this->surface = $surface;
        }

        return $this;
    }

    public function unqueueSurface(): static
    {
        if($this->opened())
        {
            $this->logFailure("Display [{$this->name}] did not unqueue its surface: it is open.");
        }
        else
        {
            $this->surface?->release($this);
            $this->surface = null;
        }

        return $this;
    }

    public function drawingSurface(): ?DrawingSurface
    {
        return $this->surface;
    }

    /**
     * Opens the display and attaches the queued surface.
     *
     * @return bool false when there is no surface to show or the display did not open, with the reason logged
     */
    public function open(): bool
    {
        $refusal = match(true) {
            $this->opened() => 'it is open already',
            is_null($this->surface) => 'no surface is queued on it',
            default => $this->connect(),
        };

        if(!is_null($refusal))
        {
            $this->logFailure("Display [{$this->name}] did not open: {$refusal}.");
        }

        return is_null($refusal) && $this->surface->attach($this, $this->measure(), $this->back());
    }

    /**
     * Detaches the surface, which stays queued, then gives the display back.
     */
    public function close(): void
    {
        if($this->opened())
        {
            $this->surface->detach($this);
            $this->disconnect();
        }
    }

    public function showPixels(DrawingSurface $surface, PixelMemory $pixels, Rect ...$changed): bool
    {
        $refusal = match(true) {
            $surface !== $this->surface => 'the surface is not the one it hosts',
            !$this->opened() => 'it is not open',
            default => null,
        };

        if($refusal)
        {
            $this->logFailure("Display [{$this->name}] did not show its surface's pixels: {$refusal}.");
        }

        return is_null($refusal) && $this->output($pixels, ...$changed);
    }

    public function logFailure(string $message, array $context = []): void
    {
        if($this->app->has('log'))
        {
            $this->app->make('log')->warning($message, $context);
        }
    }

    /**
     * The rectangles on whole pixels, cut to the display, each widened to the pixels that share its
     * bytes. With none given, all of the display.
     *
     * @param array<Rect> $changed
     * @return list<array{int, int, int, int}> x, y, width and height
     */
    protected function onDisplay(array $changed): array
    {
        $size = $this->measure();
        [$columns, $rows] = $size->format->block();
        $results = $changed === [] ? [[0, 0, $size->width, $size->height]] : [];

        foreach($changed as $rect)
        {
            $left = max(0, intdiv((int) floor($rect->x), $columns) * $columns);
            $top = max(0, intdiv((int) floor($rect->y), $rows) * $rows);
            $right = min($size->width, (int) ceil(($rect->x + $rect->width) / $columns) * $columns);
            $bottom = min($size->height, (int) ceil(($rect->y + $rect->height) / $rows) * $rows);

            if(($right > $left) && ($bottom > $top))
            {
                $results[] = [$left, $top, $right - $left, $bottom - $top];
            }
        }

        return $results;
    }

    /**
     * Where the bytes of one rectangle from onDisplay() lie in memory of this pitch: a run for each row
     * of bytes, or a single one when the rows lie end to end.
     *
     * @param array{int, int, int, int} $rectangle
     * @return list<array{int, int}> each run's distance from the first byte, and its length
     */
    protected function runs(array $rectangle, int $pitch): array
    {
        [$x, $y, $width, $height] = $rectangle;
        $format = $this->measure()->format;
        $rows = $format->block()[1];

        // Rows that share a byte are one row of bytes, and a column's bits are all in its own byte.
        $bits = $format->bits() * $rows;
        $start = intdiv($x * $bits, 8);
        $length = intdiv(($x + $width) * $bits + 7, 8) - $start;
        $first = intdiv($y, $rows);
        $count = intdiv($y + $height + $rows - 1, $rows) - $first;

        if($length === $pitch)
        {
            return [[$first * $pitch, $length * $count]];
        }

        return array_map(fn(int $row): array => [$row * $pitch + $start, $length], range($first, $first + $count - 1));
    }
}
