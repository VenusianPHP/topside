<?php

namespace Surface\Painting\Routing;

use Closure;
use Throwable;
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
use Surface\Contracts\Painting\ReadiesSurfaces;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Painting\Exceptions\PaintingException;
use Surface\Contracts\Painting\Shading\PaintsSurface;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Surface\Contracts\Painting\Shading\PresentSync;
use Surface\Contracts\Drawing\AnnouncesLeaving;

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
 *
 * Before a prepare on a surface is sent, the library's bridge on this side readies the surface: what
 * the painter draws on is made and joined to the window here, on the thread that owns the window,
 * and the painter is handed the result. It is taken out again once the painter no longer draws on it.
 *
 * tell() hands a message to a drawer where the painter runs and answers a promise. It keeps its
 * place among the frames: told while a frame is in flight, it is sent once that frame is back, and
 * told after a frame that waits, it is sent once that frame, or the newer one that took its place,
 * is back.
 */
class RoutedPainter implements PaintsMemory, PaintsSurface
{
    private ?PixelMemory $memory = null;

    private ?DrawingSurface $surface = null;

    /** What the bridge readied on this side for the surface the painter is prepared on. */
    private ?NativeHandle $readied = null;

    /** @var (Closure(): void)|null takes back what the painter registered with the surface it is prepared on */
    private ?Closure $unregister = null;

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

    /** @var list<array{drawer: string, message: string, promise: Promise}> told while a frame was in flight: sent once it is back */
    private array $told_ahead = [];

    /** @var list<array{drawer: string, message: string, promise: Promise}> told after the frame that waits: sent once that one is back */
    private array $told_behind = [];

    public function __construct(
        public readonly string $name,
        private readonly PaintingWorker $worker,
        private readonly LoopInterface $loop,
        private readonly ?ReadiesSurfaces $surfaces = null,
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

    /**
     * Whether no other painter runs on this one's thread or process as things stand: nothing else
     * then holds up what it is asked.
     */
    public function alone(): bool
    {
        return $this->worker->painterCount() <= 1;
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
        $this->unregistered();
        $this->geometry = new SurfaceGeometry($geometry->width, $geometry->height, $geometry->scale, $format, $geometry->rotation);
        $this->repainted = [];
        $this->drawsOn(null);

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
        $readied = $this->ready($handle, $geometry);

        if (!$this->worker->prepareOn($this->name, $geometry, $readied, $api)) {
            $this->unready($readied);

            return false;
        }

        $this->memory = null;
        $this->surface = $surface;
        $this->generation = $surface->generation();
        $this->geometry = $geometry;
        $this->repainted = [];
        $this->drawsOn($readied);
        $this->registerWith($surface);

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
                $this->unregistered();
                $this->geometry = new SurfaceGeometry($geometry->width, $geometry->height, $geometry->scale, $format, $geometry->rotation);
                $this->repainted = [];
                $this->drawsOn(null);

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
        // Readied here and now, on the thread that owns the window, before the prepare is sent.
        $readied = $this->ready($handle, $geometry);

        return $this->worker
            ->preparingOn($this->name, $geometry, $readied, $api)
            ->then(function (bool $prepared) use ($surface, $geometry, $generation, $readied): bool {
                if (!$prepared) {
                    $this->unready($readied);

                    return false;
                }

                $this->memory = null;
                $this->surface = $surface;
                $this->generation = $generation;
                $this->geometry = $geometry;
                $this->repainted = [];
                $this->drawsOn($readied);
                $this->registerWith($surface);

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

    /**
     * Hands a message to the drawer of that name where the painter runs, outside a frame. Nothing
     * waits here: the promise settles with the drawer's answer.
     *
     * @return Promise<string> rejected with a PaintingException when no drawer has that name where the
     *                         painter runs, the drawer threw, the painting side was lost, or the
     *                         painter was released before the message was sent
     */
    public function tell(string $drawer, string $message): Promise
    {
        if (is_null($this->in_flight)) {
            return $this->worker->telling($this->name, $drawer, $message);
        }

        $told = ['drawer' => $drawer, 'message' => $message, 'promise' => $this->loop->promise()];

        if (is_null($this->waiting)) {
            $this->told_ahead[] = $told;
        } else {
            $this->told_behind[] = $told;
        }

        return $told['promise'];
    }

    /**
     * Asks the painter, where it runs, to leave the surface it is prepared on, and keep its programs,
     * its meshes and textures and its own targets. Nothing waits here. A frame in flight is painted
     * first, on the surface as it still is. From this call the painter is on no surface on this side;
     * what the bridge readied on the window's side is taken out once the painter has answered.
     *
     * @return Promise<bool> true once the painter has let the surface go where it runs; false when it
     *                       was on none
     */
    public function leaving(): Promise
    {
        $this->unregistered();

        if (is_null($this->surface)) {
            return $this->settled(false);
        }

        $left = $this->worker->leaving($this->name);
        $this->surface = null;
        $this->geometry = null;
        $this->repainted = [];
        $readied = $this->readied;
        $this->readied = null;

        return is_null($readied) ? $left : $left->then(function (bool $done) use ($readied): bool {
            $this->unready($readied);

            return $done;
        });
    }

    /**
     * How the painter shows a frame on its surface, as it last said: when it was prepared there,
     * where config's way is asked of it, and when it answered syncing().
     */
    public function sync(): PresentSync
    {
        return $this->worker->shows($this->name);
    }

    /**
     * Asks the painter, where it runs, to show its frames that way. Nothing waits here.
     *
     * @return Promise<bool> false when the painter is not on a surface, or its library or its surface
     *                       has not that way; the painter then keeps the way it had
     */
    public function syncing(PresentSync $sync): Promise
    {
        return $this->worker->syncing($this->name, $sync);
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
        $this->untold();
        $this->worker->release($this->name);
        $this->memory = null;
        $this->surface = null;
        $this->unregistered();
        $this->geometry = null;
        $this->repainted = [];
        $this->drawsOn(null);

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
        $this->untold();
        $released = $this->worker->releasing($this->name);
        $this->memory = null;
        $this->surface = null;
        $this->unregistered();
        $this->geometry = null;
        $this->repainted = [];
        $readied = $this->readied;
        $this->readied = null;

        // What was readied for the painter is taken out once the painter has let its target go.
        return is_null($readied) ? $released : $released->then(function (bool $done) use ($readied): bool {
            $this->unready($readied);

            return $done;
        });
    }

    /**
     * What the painter is to be handed for the surface's handle: what the bridge on this side made
     * and joined to the window, or the handle itself where the library makes nothing here.
     */
    private function ready(NativeHandle $handle, SurfaceGeometry $geometry): NativeHandle
    {
        return is_null($this->surfaces) ? $handle : $this->surfaces->readySurface($handle, $geometry);
    }

    /**
     * Takes out what was readied, unless the painter still draws on it.
     */
    private function unready(NativeHandle $readied): void
    {
        if (!is_null($this->surfaces) && ($readied != $this->readied)) {
            $this->surfaces->leaveSurface($readied);
        }
    }

    /**
     * The painter now draws on what was readied, or on no surface: what it drew on before is taken out
     * when it is another.
     */
    private function drawsOn(?NativeHandle $readied): void
    {
        $before = $this->readied;
        $this->readied = $readied;

        if (!is_null($before)) {
            $this->unready($before);
        }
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

        // What was told while this frame was in flight goes now, ahead of the frame that waited.
        $told = $this->told_ahead;
        $this->told_ahead = [];

        foreach ($told as $one) {
            $this->pass($one);
        }

        if (!is_null($this->waiting)) {
            $next = $this->waiting;
            $this->waiting = null;
            $this->told_ahead = $this->told_behind;
            $this->told_behind = [];
            $this->send($next);
        }

        $frame['promise']->resolve($result);
    }

    /**
     * Sends a held message to its drawer and settles its promise as the worker's is settled.
     *
     * @param array{drawer: string, message: string, promise: Promise} $told
     */
    private function pass(array $told): void
    {
        $this->worker->telling($this->name, $told['drawer'], $told['message'])->then(
            fn(string $answer) => $told['promise']->resolve($answer),
            fn(Throwable $refused) => $told['promise']->reject($refused),
        );
    }

    /**
     * Rejects every message still held: its painter is released before it could be sent.
     */
    /**
     * Registers with a surface that says when it is about to lose its backing, in place of any
     * registration with the surface before it.
     */
    private function registerWith(DrawingSurface $surface): void
    {
        $this->unregistered();

        if ($surface instanceof AnnouncesLeaving) {
            $this->unregister = $surface->onLeaving(fn (): Promise => $this->leaving());
        }
    }

    private function unregistered(): void
    {
        if (!is_null($this->unregister)) {
            ($this->unregister)();
            $this->unregister = null;
        }
    }

    private function untold(): void
    {
        $held = [...$this->told_ahead, ...$this->told_behind];
        $this->told_ahead = [];
        $this->told_behind = [];

        foreach ($held as $told) {
            $told['promise']->reject(new PaintingException(
                "Painter [{$this->name}] was released before drawer [{$told['drawer']}] was told.",
            ));
        }
    }

    private function drop(): void
    {
        if (!is_null($this->waiting)) {
            $dropped = $this->waiting;
            $this->waiting = null;
            // What was told after the dropped frame is now ahead of whatever frame comes next.
            $this->told_ahead = [...$this->told_ahead, ...$this->told_behind];
            $this->told_behind = [];
            $dropped['promise']->resolve(PaintingFrameResult::droppedFrame());
        }
    }
}
