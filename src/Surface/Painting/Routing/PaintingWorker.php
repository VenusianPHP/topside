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
 * attach(), prepare(), prepareOn(), takeShaders() and release() wait for the painting side's answer,
 * for a caller with no loop running. Each has a twin that does not: attaching(), preparing(),
 * preparingOn(), takingShaders() and releasing() send the same message and answer a promise the
 * caller's loop settles, as render() does for a frame. Messages are answered in the order they were
 * sent, so a frame sent after a twin is painted after it.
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
     * As attach(), without waiting.
     *
     * @return Promise<bool> true once the painter is attached, false when the worker could not attach it
     */
    public function attaching(string $name): Promise;

    /**
     * As prepare(), without waiting.
     *
     * @return Promise<PixelMemory|null> the memory the painter paints into, null when it refused
     */
    public function preparing(
        string $name,
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): Promise;

    /**
     * As prepareOn(), without waiting.
     *
     * @return Promise<bool>
     */
    public function preparingOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): Promise;

    /**
     * As takeShaders(), without waiting. With $lazily false the promise settles once every shader of
     * the set is compiled.
     *
     * @return Promise<bool>
     */
    public function takingShaders(string $name, ShaderSet $set, bool $lazily): Promise;

    /**
     * As release(), without waiting.
     *
     * @return Promise<bool> true once the painter's target is let go
     */
    public function releasing(string $name): Promise;

    /**
     * How many recorded objects the painting side holds for frames still to come.
     */
    public function heldObjects(): int;

    public function shutdown(): void;
}
