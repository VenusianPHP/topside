<?php

namespace Surface\Muxing;

use WeakReference;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintsMemory;

/**
 * Writes what a painter painted in the format one surface's host shows. The surface keeps it while its
 * geometry and backing stay as they are, so what it wrote before stands and only what changed is written.
 */
class SurfaceMuxer
{
    private ?MuxingRoute $route = null;

    /** @var list<PixelBuffer> one for each step that is not in place, and one for rows copied for a first step that is */
    private array $buffers = [];

    /** @var WeakReference<PaintsMemory>|null the painter whose frame was written last */
    private ?WeakReference $painter = null;

    /** Whether the host's lent memory was refused by the driver, which then writes to a buffer. */
    private bool $lent_refused = false;

    /** Whether the whole frame is written next, whatever changed. */
    private bool $whole = true;

    public function __construct(
        private readonly PixelMuxingRouter $router,
    ) {}

    /**
     * The painter's last frame in the format the surface's host states; null when no driver converts it,
     * there is no memory for it, or a driver refused.
     */
    public function mux(DrawingSurface $surface, PaintsMemory $painter): ?MuxedFrame
    {
        $size = $surface->geometry();
        $source = $painter->memory();
        $from = $painter->geometry()?->format ?? PixelFormat::ARGB8888;
        $route = $this->router->route($from, $size->format);

        if (is_null($route) || is_null($source)) {
            return null;
        }

        if ($route !== $this->route) {
            $this->release();
            $this->route = $route;
        }

        if ($this->painter?->get() !== $painter) {
            $this->painter = WeakReference::create($painter);
            $this->whole = true;
        }

        $results = null;
        $lent = $surface->backing()?->memory;
        $first = $route->steps[0];

        // A chain is not finished in lent memory, which may be on screen: the step before the last
        // would show. A step in place starts from a copy of the painter's rows, for the same reason.
        if (count($route->steps) === 1 && !$first->conversion->in_place && !is_null($lent) && !$this->lent_refused) {
            $results = $this->write($size, $from, $source, $painter->repainted(), [$lent]);

            if (is_null($results)) {
                $this->lent_refused = true;
                $this->whole = true;
            }
        }

        if (is_null($results) && $this->buffer($size, $from, $source)) {
            $targets = array_map(fn (PixelBuffer $buffer) => $buffer->memory(), $this->buffers);
            $results = $this->write($size, $from, $source, $painter->repainted(), $targets);
        }

        $this->whole = is_null($results);

        return $results;
    }

    /**
     * Says the frame written last did not reach the host, so the next one is written whole.
     */
    public function notShown(): void
    {
        $this->whole = true;
    }

    public function release(): void
    {
        foreach ($this->buffers as $buffer) {
            $buffer->release();
        }

        $this->buffers = [];
        $this->route = null;
        $this->painter = null;
        $this->lent_refused = false;
        $this->whole = true;
    }

    /**
     * Runs every step on one rectangle before the next rectangle. Rectangles may overlap, and a step in
     * place run twice on the same pixels may undo itself; this way the first step writes them afresh.
     *
     * @param list<Rect> $repainted
     * @param non-empty-list<PixelMemory> $targets one for each buffer the route needs, in order
     */
    private function write(SurfaceGeometry $size, PixelFormat $from, PixelMemory $source, array $repainted, array $targets): ?MuxedFrame
    {
        $areas = $this->areas($size, $from, $repainted);

        foreach ($areas as $area) {
            $at = $source;
            $next = 0;

            if ($this->route->steps[0]->conversion->in_place) {
                $this->copyRows($from, $source, $targets[0], $area);
                $at = $targets[$next++];
            }

            foreach ($this->route->steps as $step) {
                $target = $step->conversion->in_place ? $at : $targets[$next++];

                if (!$step->converter->convert($step->conversion, $size, $at, $target, $area)) {
                    return null;
                }

                $at = $target;
            }
        }

        return new MuxedFrame($targets[count($targets) - 1], $areas);
    }

    /**
     * What is written of the frame: the rectangles repainted, on whole pixels and inside the frame, each
     * widened to the pixels that share its bytes in any format on the way.
     *
     * @param list<Rect> $repainted
     * @return list<Rect>
     */
    private function areas(SurfaceGeometry $size, PixelFormat $from, array $repainted): array
    {
        if ($this->whole) {
            return [new Rect(0.0, 0.0, (float) $size->width, (float) $size->height)];
        }

        [$columns, $rows] = $from->block();

        foreach ($this->route->steps as $step) {
            [$across, $down] = $step->conversion->to->block();
            $columns = max($columns, $across);
            $rows = max($rows, $down);
        }

        // Rows copied for a step in place are copied whole, so they are converted whole.
        if ($this->route->steps[0]->conversion->in_place) {
            $columns = $size->width;
        }

        $results = [];

        foreach ($repainted as $rect) {
            $left = max(0, intdiv((int) floor($rect->x), $columns) * $columns);
            $top = max(0, intdiv((int) floor($rect->y), $rows) * $rows);
            $right = min($size->width, (int) ceil(($rect->x + $rect->width) / $columns) * $columns);
            $bottom = min($size->height, (int) ceil(($rect->y + $rect->height) / $rows) * $rows);

            if ($right > $left && $bottom > $top) {
                $results[] = new Rect((float) $left, (float) $top, (float) ($right - $left), (float) ($bottom - $top));
            }
        }

        return $results;
    }

    /**
     * Copies the rows of $area, whole, so a step in place never writes on the painter's frame.
     */
    private function copyRows(PixelFormat $from, PixelMemory $source, PixelMemory $target, Rect $area): void
    {
        $rows = $from->block()[1];
        $offset = intdiv((int) $area->y, $rows) * $source->pitch;
        $length = (int) ceil($area->height / $rows) * $source->pitch;

        memcpy($target->address + $offset, $source->address + $offset, $length);
    }

    /**
     * Makes the route's buffers the first time they are needed.
     */
    private function buffer(SurfaceGeometry $size, PixelFormat $from, PixelMemory $source): bool
    {
        if ($this->buffers !== []) {
            return true;
        }

        $wanted = [];

        if ($this->route->steps[0]->conversion->in_place) {
            $wanted[] = [$source->pitch, $from];
        }

        foreach ($this->route->steps as $step) {
            if (!$step->conversion->in_place) {
                $wanted[] = [$step->converter->pitch($step->conversion, $size->width), $step->conversion->to];
            }
        }

        $buffers = [];

        foreach ($wanted as [$pitch, $format]) {
            $buffer = PixelBuffer::make($pitch, (int) ceil($size->height / $format->block()[1]));

            if (is_null($buffer)) {
                return false;
            }

            $buffers[] = $buffer;
        }

        $this->buffers = $buffers;

        return true;
    }
}
