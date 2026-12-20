<?php

namespace Surface\Painting\Routing;

use Surface\Drawing\CommandBuffer;
use Voyager\Contracts\IOPools\Promise;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Painting\Shading\ShaderSet;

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
     * Prepares the painter on a surface's native handle, at the surface's geometry, with the API
     * name its host was asked to suit.
     *
     * @return bool false for a worker in another process, where the handle means nothing, for a
     *              painter that does not paint on a surface, and when the painter refused
     */
    public function prepareOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): bool;

    /**
     * Hands the painter a shader set, to compile whole or as each shader is first needed.
     *
     * @return bool false for a painter that takes no shaders, which is not logged, and when it refused
     */
    public function takeShaders(string $name, ShaderSet $set, bool $lazily): bool;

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
