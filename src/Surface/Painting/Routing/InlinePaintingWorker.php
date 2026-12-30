<?php

namespace Surface\Painting\Routing;

use Throwable;
use Surface\Drawing\CommandBuffer;
use Voyager\Contracts\IOPools\Promise;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\TakesShaders;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Surface\Contracts\Painting\TellsDrawers;
use Surface\Contracts\Painting\Exceptions\PaintingException;
use Surface\Contracts\Painting\Shading\PresentSync;
use Surface\Contracts\Painting\Shading\SyncsFrames;
use Surface\Contracts\Painting\Shading\LeavesSurfaces;

/**
 * Runs the bridge and its painters in the calling process. A frame is painted on the spot and its
 * promise is already settled, so a caller is written once for every route.
 */
class InlinePaintingWorker implements PaintingWorker
{
    /** @var array<string, true> */
    private array $attached = [];

    private bool $brought_online = false;

    private RoutedSurfaces $surfaces;

    public function __construct(
        private readonly PaintingBridge $bridge,
        private readonly LoopInterface $loop,
    ) {
        $this->surfaces = new RoutedSurfaces($bridge);
    }

    public function route(): PaintingRoute
    {
        return PaintingRoute::INLINE;
    }

    public function painterCount(): int
    {
        return count($this->attached);
    }

    public function attach(string $name): void
    {
        if (empty($this->attached) && !$this->bridge->online()) {
            $this->brought_online = $this->bridge->bringOnline();
        }

        $this->attached[$name] = true;
    }

    public function prepare(
        string $name,
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): ?PixelMemory {
        $this->attach($name);
        $painter = $this->bridge->painter($name);

        if (is_null($painter) || !$painter->prepare($geometry, $format, $into)) {
            return null;
        }

        return $painter instanceof PaintsMemory ? $painter->memory() : null;
    }

    public function prepareOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): bool
    {
        $this->attach($name);

        return $this->surfaces->prepare($name, $geometry, $handle, $api);
    }

    public function takeShaders(string $name, ShaderSet $set, bool $lazily): bool
    {
        $this->attach($name);
        $painter = $this->bridge->painter($name);

        return ($painter instanceof TakesShaders) && ($lazily ? $painter->lazily($set) : $painter->load($set));
    }

    public function render(string $name, CommandBuffer $buffer, array $changed = []): Promise
    {
        $promise = $this->loop->promise();
        $promise->resolve($this->paint($name, $buffer, $changed));

        return $promise;
    }

    public function release(string $name): void
    {
        $painter = $this->bridge->painter($name);
        $painter?->release();
        $this->surfaces->forget($name);

        unset($this->attached[$name]);

        if (empty($this->attached) && $this->brought_online) {
            $this->bridge->takeOffline();
            $this->brought_online = false;
        }
    }

    /*
     * Inline, the twins that do not wait have nothing to wait for: the work is done on the spot, in
     * the calling process, and each promise is already settled.
     */

    public function attaching(string $name): Promise
    {
        $this->attach($name);

        return $this->settled(true);
    }

    public function preparing(
        string $name,
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): Promise {
        return $this->settled($this->prepare($name, $geometry, $format, $into));
    }

    public function preparingOn(string $name, SurfaceGeometry $geometry, NativeHandle $handle, ?string $api = null): Promise
    {
        return $this->settled($this->prepareOn($name, $geometry, $handle, $api));
    }

    public function takingShaders(string $name, ShaderSet $set, bool $lazily): Promise
    {
        return $this->settled($this->takeShaders($name, $set, $lazily));
    }

    public function releasing(string $name): Promise
    {
        $this->release($name);

        return $this->settled(true);
    }

    public function telling(string $name, string $drawer, string $message): Promise
    {
        $promise = $this->loop->promise();
        $painter = $this->bridge->painter($name);

        try {
            if (!($painter instanceof TellsDrawers)) {
                throw new PaintingException(is_null($painter) ? "There is no painter [{$name}]." : "Painter [{$name}] tells no drawers.");
            }

            $promise->resolve($painter->tell($drawer, $message));
        } catch (Throwable $thrown) {
            $promise->reject(($thrown instanceof PaintingException) ? $thrown : new PaintingException($thrown::class.': '.$thrown->getMessage(), 0, $thrown));
        }

        return $promise;
    }

    public function syncing(string $name, PresentSync $sync): Promise
    {
        $painter = $this->bridge->painter($name);

        return $this->settled(($painter instanceof SyncsFrames) && $painter->setSync($sync));
    }

    public function leaving(string $name): Promise
    {
        $painter = $this->bridge->painter($name);

        return $this->settled(($painter instanceof LeavesSurfaces) && !is_null($painter->surface()) && $painter->leaveSurface());
    }

    public function shows(string $name): PresentSync
    {
        $painter = $this->bridge->painter($name);

        return ($painter instanceof SyncsFrames) ? $painter->sync() : PresentSync::SYNCED;
    }

    public function heldObjects(): int
    {
        return 0;
    }

    public function shutdown(): void
    {
        foreach (array_keys($this->attached) as $name) {
            $this->release($name);
        }
    }

    /**
     * @param list<Rect> $changed
     */
    private function paint(string $name, CommandBuffer $buffer, array $changed): PaintingFrameResult
    {
        $painter = $this->bridge->painter($name);

        if (is_null($painter)) {
            return PaintingFrameResult::failed("There is no painter [{$name}].");
        }

        try {
            $ok = $painter->render($buffer, ...$changed);
        } catch (Throwable $e) {
            return PaintingFrameResult::failed($e::class.': '.$e->getMessage());
        }

        $repainted = $painter instanceof PaintsMemory ? $painter->repainted() : [];
        $memory = $painter instanceof PaintsMemory ? $painter->memory() : null;

        return new PaintingFrameResult($ok, $repainted, $memory, error: $ok ? null : "Painter [{$name}] did not paint the frame.");
    }

    private function settled(mixed $value): Promise
    {
        $promise = $this->loop->promise();
        $promise->resolve($value);

        return $promise;
    }
}
