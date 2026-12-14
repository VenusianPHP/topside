<?php

namespace Surface\Painting\Routing;

use Surface\Drawing\CommandBuffer;
use Voyager\Contracts\IOPools\Promise;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingFrameResult;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * A painter pinned to one PaintingWorker. At most one frame is in flight and one waits behind it: a
 * frame submitted while one already waits takes its place, and the frame it replaced is answered as
 * dropped. Nobody reads the painter's memory between a submit() and its promise settling.
 */
class RoutedPainter
{
    private ?PixelMemory $memory = null;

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
        $this->worker->attach($this->name);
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

    /**
     * @return list<Rect>
     */
    public function repainted(): array
    {
        return $this->repainted;
    }

    public function prepare(
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): bool {
        $memory = $this->worker->prepare($this->name, $geometry, $format, $into);

        if (is_null($memory)) {
            return false;
        }

        $this->memory = $memory;
        $this->repainted = [];

        return true;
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
        $this->repainted = [];

        return $this;
    }

    /**
     * @param array{buffer: CommandBuffer, changed: list<Rect>, promise: Promise} $frame
     */
    private function send(array $frame): void
    {
        $this->in_flight = $frame;
        $this->worker
            ->render($this->name, $frame['buffer'], $frame['changed'])
            ->then(fn(PaintingFrameResult $result) => $this->answered($result));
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
