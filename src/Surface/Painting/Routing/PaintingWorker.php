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

/**
 * Where a painter runs: inline, in a worker process, or on a thread. A worker owns its painters and
 * brings their library online before the first one and takes it offline after the last.
 *
 * Attaching, preparing and releasing block: they happen once per target. A frame does not: render()
 * answers a promise the caller's loop settles.
 */
interface PaintingWorker
{
    public function route(): PaintingRoute;

    public function painterCount(): int;

    public function attach(string $name): void;

    public function prepare(
        string $name,
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): ?PixelMemory;

    /**
     * Sends one frame. The promise always fulfils, with a failed result when the frame was not painted.
     *
     * @param list<Rect> $changed
     * @return Promise<PaintingFrameResult>
     */
    public function render(string $name, CommandBuffer $buffer, array $changed = []): Promise;

    public function release(string $name): void;

    /**
     * How many recorded objects the painting side holds for frames still to come.
     */
    public function heldObjects(): int;

    public function shutdown(): void;
}
