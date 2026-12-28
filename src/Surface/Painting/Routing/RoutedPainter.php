<?php

namespace Surface\Painting\Routing;

use Closure;
use Surface\Muxing\Muxing;
use Surface\Drawing\CommandBuffer;
use Surface\Drawing\ShaderSurface;
use Voyager\Contracts\IOPools\Promise;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Painting\Shading\PaintsSurface;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * A painter pinned to one PaintingWorker. At most one frame is in flight and one waits behind it: a
 * frame submitted while one already waits takes its place, and the frame it replaced is answered as
 * dropped. Nobody reads the painter's memory between a submit() and its promise settling, except
 * what onPainted() is given, which runs before the next frame is sent.
 *
 * Prepared on a surface, it holds no memory: its painter draws on the surface's handle and shows each
 * frame itself. Before a frame is sent the surface's generation is compared, and the painter is
 * prepared on it again when it differs, without waiting: the frame goes once that is answered.
 *
 * It is made without waiting for its worker to attach it. prepare(), prepareOn(), takeShaders() and
 * release() wait for the painting side, for a caller with no loop running. preparing(),
 * preparingOn(), takingShaders() and releasing() do not: each answers a promise, and what is asked
 * is answered in the order it was asked, so a frame submitted after one of them is painted after it.
 */
class RoutedPainter implements PaintsMemory, PaintsSurface
{
    private ?PixelMemory $memory = null;

    private ?DrawingSurface $surface = null;

    /** The surface's generation when the painter was last prepared on it. */
    private int $generation = 0;

    /** The geometry it was prepared for, with the format it was prepared in. */
    private ?SurfaceGeometry $geometry = null;

    private ?Closure $painted = null;

    /** @var list<Rect> */
    private array $repainted = [];

    /** @var array{buffer: CommandBuffer, changed: list<Rect>, promise: Promise}|null */
    private ?array $in_flight = null;

    /** @var array{buffer: CommandBuffer, changed: list<Rect>, promise: Promise}|null */
    private ?array $waiting = null;

    public function __construct(
        public readonly string $name,
        private readonly PaintingWorker $worker,
        private readonly LoopInterface $loop,
    ) {
        $this->worker->attaching($this->name);
    }

    public function route(): PaintingRoute
    {
        return $this->worker->route();
    }

    public function worker(): PaintingWorker
    {
        return $this->worker;
    }

    public function memory(): ?PixelMemory
    {
        return $this->memory;
    }

    public function geometry(): ?SurfaceGeometry
    {
        return $this->geometry;
    }

    /**
     * The formats it is known to paint: ARGB8888, which every painter paints, and the one it was last
     * prepared in, which its painter on the worker took.
     *
     * @return list<PixelFormat>
     */
    public function formats(): array
    {
        $format = $this->geometry?->format;

        return (is_null($format) || ($format == PixelFormat::ARGB8888))
            ? [PixelFormat::ARGB8888]
            : [PixelFormat::ARGB8888, $format];
    }

    /**
     * @return list<Rect>
     */
    public function repainted(): array
    {
        return $this->repainted;
    }

    /**
     * Calls $painted with each frame's PaintingFrameResult once its memory and repainted rectangles are
     * kept, and before the frame waiting behind it is sent: the memory holds that frame while it runs,
     * so a frame is shown before the painter writes the next one into the same memory. Null stops it.
     *
     * @param (Closure(PaintingFrameResult): mixed)|null $painted
     */
    public function onPainted(?Closure $painted): static
    {
        $this->painted = $painted;

        return $this;
    }

    /**
     * Prepares the painter where it runs. The format may be another than the one the geometry says is
     * shown when a muxer converts it.
     *
     * @return bool false when the painter refused, or nothing converts its format to the one shown
     */
    public function prepare(
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): bool {
        if (!is_null($geometry->format) && !Muxing::reaches($format, $geometry->format)) {
            return false;
        }

        $memory = $this->worker->prepare($this->name, $geometry, $format, $into);

        if (is_null($memory)) {
            return false;
        }

        $this->memory = $memory;
        $this->surface = null;
        $this->geometry = new SurfaceGeometry($geometry->width, $geometry->height, $geometry->scale, $format, $geometry->rotation);
        $this->repainted = [];

        return true;
    }

    /**
     * Prepares the painter, where it runs, on the surface's native handle.
     *
     * @return bool false for a surface that cannot be drawn on or whose host gave no handle, and when
     *              the worker or the painter refused; the painter is then left as it was
     */
    public function prepareOn(DrawingSurface $surface): bool
    {
        $geometry = $surface->geometry();
        $handle = $surface->backing()?->handle;

        if (!$surface->drawable() || is_null($handle)) {
            return false;
        }

        $api = ($surface instanceof ShaderSurface) ? $surface->api : null;

        if (!$this->worker->prepareOn($this->name, $geometry, $handle, $api)) {
            return false;
        }

        $this->memory = null;
        $this->surface = $surface;
        $this->generation = $surface->generation();
        $this->geometry = $geometry;
        $this->repainted = [];

        return true;
    }

    public function surface(): ?DrawingSurface
    {
        return $this->surface;
    }

    /**
     * As prepare(), without waiting for the painter.
     *
     * @return Promise<bool> false when the painter refused, or nothing converts its format to the one shown
     */
    public function preparing(
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): Promise {
        if (!is_null($geometry->format) && !Muxing::reaches($format, $geometry->format)) {
            return $this->settled(false);
        }

        return $this->worker
            ->preparing($this->name, $geometry, $format, $into)
            ->then(function (?PixelMemory $memory) use ($geometry, $format): bool {
                if (is_null($memory)) {
                    return false;
                }

                $this->memory = $memory;
                $this->surface = null;
                $this->geometry = new SurfaceGeometry($geometry->width, $geometry->height, $geometry->scale, $format, $geometry->rotation);
                $this->repainted = [];

                return true;
            });
    }

    /**
     * As prepareOn(), without waiting for the painter. The surface is taken as it is when this is
     * called: its geometry, its handle and its generation.
     *
     * @return Promise<bool> false for a surface that cannot be drawn on or whose host gave no handle, and
     *                       when the worker or the painter refused; the painter is then left as it was
     */
    public function preparingOn(DrawingSurface $surface): Promise
    {
        $geometry = $surface->geometry();
        $handle = $surface->backing()?->handle;

        if (!$surface->drawable() || is_null($handle)) {
            return $this->settled(false);
        }

        $api = ($surface instanceof ShaderSurface) ? $surface->api : null;
        $generation = $surface->generation();

        return $this->worker
            ->preparingOn($this->name, $geometry, $handle, $api)
            ->then(function (bool $prepared) use ($surface, $geometry, $generation): bool {
                if (!$prepared) {
                    return false;
                }

                $this->memory = null;
                $this->surface = $surface;
                $this->generation = $generation;
                $this->geometry = $geometry;
                $this->repainted = [];

                return true;
            });
    }

    /**
     * As takeShaders(), without waiting for the painter. With $lazily false the promise settles once
     * every shader of the set is compiled, where the painter runs.
     *
     * @return Promise<bool> false for a painter that takes no shaders, and when it refused
     */
    public function takingShaders(ShaderSet $set, bool $lazily = false): Promise
    {
        return $this->worker->takingShaders($this->name, $set, $lazily);
    }

    /**
     * Hands the painter, where it runs, a shader set to compile whole or as each shader is first needed.
     *
     * @return bool false for a painter that takes no shaders, and when it refused
     */
    public function takeShaders(ShaderSet $set, bool $lazily = false): bool
    {
        return $this->worker->takeShaders($this->name, $set, $lazily);
    }

    /**
     * Sends a frame, or holds it behind the one in flight. The promise settles once the frame is
     * painted, has failed, or was dropped for a newer one.
     *
     * @return Promise<PaintingFrameResult>
     */
    public function submit(CommandBuffer $buffer, Rect ...$changed): Promise
    {
        $frame = ['buffer' => $buffer, 'changed' => array_values($changed), 'promise' => $this->loop->promise()];

        if (is_null($this->in_flight)) {
            $this->send($frame);
        } else {
            $this->drop();
            $this->waiting = $frame;
        }

        return $frame['promise'];
    }

    public function inFlight(): bool
    {
        return !is_null($this->in_flight);
    }

    public function hasPendingFrame(): bool
    {
        return !is_null($this->waiting);
    }

    public function release(): static
    {
        $this->drop();
        $this->worker->release($this->name);
        $this->memory = null;
        $this->surface = null;
        $this->geometry = null;
        $this->repainted = [];

        return $this;
    }

    /**
     * As release(), without waiting for the painter. The painter holds nothing from the moment this
     * is called.
     *
     * @return Promise<bool> true once its target is let go where it runs
     */
    public function releasing(): Promise
    {
        $this->drop();
        $released = $this->worker->releasing($this->name);
        $this->memory = null;
        $this->surface = null;
        $this->geometry = null;
        $this->repainted = [];

        return $released;
    }

    /**
     * Sends the frame. When the painter's surface changed since it was last prepared on it, the
     * prepare goes first and the frame follows once it is answered; nothing waits here.
     *
     * @param array{buffer: CommandBuffer, changed: list<Rect>, promise: Promise} $frame
     */
    private function send(array $frame): void
    {
        $this->in_flight = $frame;

        if (is_null($this->surface) || ($this->surface->generation() === $this->generation)) {
            $this->paint($frame);

            return;
        }

        $this->preparingOn($this->surface)->then(function (bool $followed) use ($frame): void {
            if ($this->in_flight !== $frame) {
                return;
            }

            if ($followed) {
                $this->paint($frame);
            } else {
                $this->answered(PaintingFrameResult::failed("Painter [{$this->name}] could not follow its surface's change."));
            }
        });
    }

    /**
     * @param array{buffer: CommandBuffer, changed: list<Rect>, promise: Promise} $frame
     */
    private function paint(array $frame): void
    {
        $this->worker
            ->render($this->name, $frame['buffer'], $frame['changed'])
            ->then(fn(PaintingFrameResult $result) => $this->answered($result));
    }

    private function settled(mixed $value): Promise
    {
        $promise = $this->loop->promise();
        $promise->resolve($value);

        return $promise;
    }

    private function answered(PaintingFrameResult $result): void
    {
        $frame = $this->in_flight;
        $this->in_flight = null;

        if ($result->ok) {
            $this->repainted = $result->repainted;
        }

        if (!is_null($result->memory)) {
            $this->memory = $result->memory;
        }

        if (!is_null($this->painted) && !$result->dropped) {
            ($this->painted)($result);
        }

        if (!is_null($this->waiting)) {
            $next = $this->waiting;
            $this->waiting = null;
            $this->send($next);
        }

        $frame['promise']->resolve($result);
    }

    private function drop(): void
    {
        if (!is_null($this->waiting)) {
            $dropped = $this->waiting;
            $this->waiting = null;
            $dropped['promise']->resolve(PaintingFrameResult::droppedFrame());
        }
    }
}
