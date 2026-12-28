<?php

namespace Venusian\Topside\Tests\Fixtures\Painting\Routing;

use Surface\Drawing\CommandBuffer;
use Surface\Painting\Routing\PaintingWorker;
use Voyager\Contracts\IOPools\Promise;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * A painting worker that answers nothing until the test tells it to. Every call is recorded in
 * order, and each call that answers a promise holds it until letGo() settles the oldest held call
 * of that kind. A test reads what a routed painter did while an answer was still owed, with no
 * thread and no clock.
 *
 * The calls that wait in a real worker answer at once here: none of these tests is about them.
 */
class HeldPaintingWorker implements PaintingWorker
{
    /** @var list<string> the kind of every call, in the order it was made */
    public array $calls = [];

    /** @var list<array{0: string, 1: Promise}> */
    private array $held = [];

    public function __construct(private readonly LoopInterface $loop) {}

    /**
     * Settles the oldest call of that kind still held.
     */
    public function letGo(string $kind, mixed $with): void
    {
        foreach ($this->held as $at => [$held, $promise]) {
            if ($held === $kind) {
                unset($this->held[$at]);
                $this->held = array_values($this->held);
                $promise->resolve($with);

                return;
            }
        }
    }

    public function holds(string $kind): int
    {
        return count(array_filter($this->held, fn(array $held) => $held[0] === $kind));
    }

    public function route(): PaintingRoute
    {
        return PaintingRoute::THREAD;
    }

    public function painterCount(): int
    {
        return 0;
    }

    public function attach(string $name): void
    {
        $this->calls[] = 'attach';
    }

    public function prepare(
        string $name,
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): ?PixelMemory {
        $this->calls[] = 'prepare';

        return new PixelMemory(0x1000, $geometry->width * 4);
    }

    public function prepareOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): bool
    {
        $this->calls[] = 'prepareOn';

        return true;
    }

    public function takeShaders(string $name, ShaderSet $set, bool $lazily): bool
    {
        $this->calls[] = 'takeShaders';

        return true;
    }

    public function render(string $name, CommandBuffer $buffer, array $changed = []): Promise
    {
        return $this->hold('render');
    }

    public function release(string $name): void
    {
        $this->calls[] = 'release';
    }

    public function attaching(string $name): Promise
    {
        return $this->hold('attaching');
    }

    public function preparing(
        string $name,
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): Promise {
        return $this->hold('preparing');
    }

    public function preparingOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): Promise
    {
        return $this->hold('preparingOn');
    }

    public function takingShaders(string $name, ShaderSet $set, bool $lazily): Promise
    {
        return $this->hold('takingShaders');
    }

    public function releasing(string $name): Promise
    {
        return $this->hold('releasing');
    }

    public function heldObjects(): int
    {
        return 0;
    }

    public function shutdown(): void
    {
        $this->calls[] = 'shutdown';
    }

    private function hold(string $kind): Promise
    {
        $this->calls[] = $kind;
        $promise = $this->loop->promise();
        $this->held[] = [$kind, $promise];

        return $promise;
    }
}
