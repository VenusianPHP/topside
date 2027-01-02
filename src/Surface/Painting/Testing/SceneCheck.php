<?php

namespace Surface\Painting\Testing;

use Closure;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\TakesShaders;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Paints every shared scene and checks its sample points, for a painter package's test suite.
 *
 * The suite owns the memory: it hands over four closures that allocate, write, read and free it.
 * What a library cannot draw is declared, never skipped: a fallback names the scene, the log line
 * the painter must write, and which points show the scene's fallback colour. A scene that logs a
 * warning without a declared fallback fails.
 */
final class SceneCheck
{
    /** @var array<string, array{log: string, points: Closure|null}> */
    private array $fallbacks = [];

    /** @var array<string, Closure> */
    private array $library_results = [];

    private SceneLog $log;

    private ?ShaderSet $shaders = null;

    /**
     * @param Closure(int $bytes): int $allocate
     * @param Closure(int $address, string $bytes): void $write
     * @param Closure(int $address, int $bytes, int $offset): string $read
     * @param Closure(int $address): void $free
     */
    public function __construct(
        private readonly Closure $allocate,
        private readonly Closure $write,
        private readonly Closure $read,
        private readonly Closure $free,
    ) {
        $this->log = new SceneLog();
    }

    /**
     * The log to register as the application's 'log', so the painter's warnings reach the check.
     */
    public function log(): SceneLog
    {
        return $this->log;
    }

    /**
     * Declares that the library cannot draw part of a scene. Each point with a fallback colour, or
     * each one $points picks, must show that colour, and the painter must log a line containing $log.
     *
     * @param (Closure(SamplePoint): bool)|null $points
     */
    public function fallback(string $scene, string $log, ?Closure $points = null): static
    {
        $this->fallbacks[$scene] = ['log' => $log, 'points' => $points];

        return $this;
    }

    /**
     * Declares the colour the library's own formula gives where it differs from the scene's: $colour
     * answers that colour for a point, or null to keep the scene's.
     *
     * @param Closure(SamplePoint): ?int $colour
     */
    public function libraryResult(string $scene, Closure $colour): static
    {
        $this->library_results[$scene] = $colour;

        return $this;
    }

    /**
     * The shader set each scene's painter is handed whole before it is prepared, for a painter that
     * draws with shaders it is handed.
     */
    public function shaders(ShaderSet $set): static
    {
        $this->shaders = $set;

        return $this;
    }

    /**
     * Paints each scene with a painter of its own from the bridge, which must be online.
     *
     * @return list<string> what failed, empty when every scene passed
     */
    public function painters(PaintingBridge $bridge): array
    {
        $images = SceneImages::build($this->allocate, $this->write);
        $failures = [];

        try {
            foreach (PaintingScenes::all($images) as $scene) {
                $this->log->clear();
                $painter = $bridge->painter('scene:'.$scene->name);
                $pitch = $scene->width * 4;
                $target = ($this->allocate)($pitch * $scene->height);

                try {
                    if (!is_null($this->shaders) && (!($painter instanceof TakesShaders) || !$painter->load($this->shaders))) {
                        $failures[] = "[{$scene->name}] did not take the shader set [{$this->shaders->name}]";
                        continue;
                    }

                    if (is_null($painter) || !$painter->prepare(
                        new SurfaceGeometry($scene->width, $scene->height),
                        PixelFormat::ARGB8888,
                        new PixelMemory($target, $pitch),
                    )) {
                        $failures[] = "[{$scene->name}] did not prepare";
                        continue;
                    }

                    $painted = $painter->render($scene->buffer)
                        && (is_null($scene->second_buffer) || $painter->render($scene->second_buffer, ...$scene->changed));

                    if (!$painted) {
                        $failures[] = "[{$scene->name}] did not render: ".implode(' ', $this->log->warnings());
                        continue;
                    }

                    array_push($failures, ...$this->checkPoints($scene, $target, $pitch));
                    array_push($failures, ...$this->checkLog($scene));
                } finally {
                    $painter?->release();
                    ($this->free)($target);
                }
            }
        } finally {
            $images->free($this->free);
        }

        return $failures;
    }

    /**
     * Paints each scene through a route, with a painter of its own on the router. The painter's log
     * is on the far side of the route, so only the points are checked.
     *
     * @return list<string> what failed, empty when every scene passed
     */
    public function routed(PaintingRouter $router, PaintingBridge $bridge, PaintingRoute $route, LoopInterface $loop): array
    {
        $images = SceneImages::build($this->allocate, $this->write);
        $failures = [];

        try {
            foreach (PaintingScenes::all($images) as $scene) {
                $painter = $router->painter('scene:'.$scene->name, $bridge, $route);
                $pitch = $scene->width * 4;

                // A thread paints into memory this side owns; a worker process paints into its own shared memory.
                $target = $route === PaintingRoute::PROCESS ? 0 : ($this->allocate)($pitch * $scene->height);

                try {
                    if (!is_null($this->shaders) && !$painter->takeShaders($this->shaders)) {
                        $failures[] = "[{$scene->name}] did not take the shader set [{$this->shaders->name}] on the {$route->value} route";
                        continue;
                    }

                    if (!$painter->prepare(
                        new SurfaceGeometry($scene->width, $scene->height),
                        PixelFormat::ARGB8888,
                        $target === 0 ? null : new PixelMemory($target, $pitch),
                    )) {
                        $failures[] = "[{$scene->name}] did not prepare on the {$route->value} route";
                        continue;
                    }

                    $answer = $loop->await($painter->submit($scene->buffer));

                    if ($answer->ok && !is_null($scene->second_buffer)) {
                        $answer = $loop->await($painter->submit($scene->second_buffer, ...$scene->changed));
                    }

                    if (!$answer->ok) {
                        $failures[] = "[{$scene->name}] did not render on the {$route->value} route: {$answer->error}";
                        continue;
                    }

                    $memory = $painter->memory();
                    array_push($failures, ...$this->checkPoints($scene, $memory->address, $memory->pitch));
                } finally {
                    $painter->release();

                    if ($target !== 0) {
                        ($this->free)($target);
                    }
                }
            }
        } finally {
            $images->free($this->free);
        }

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function checkPoints(PaintingScene $scene, int $address, int $pitch): array
    {
        $failures = [];

        foreach ($scene->points as $point) {
            $actual = unpack('V', ($this->read)($address, 4, ($point->y * $pitch) + ($point->x * 4)))[1];
            $expected = $this->expected($scene, $point);

            if (!(new SamplePoint($point->x, $point->y, $expected))->matches($actual)) {
                $failures[] = sprintf(
                    '[%s] at (%d, %d): expected 0x%08X, got 0x%08X',
                    $scene->name,
                    $point->x,
                    $point->y,
                    $expected,
                    $actual,
                );
            }
        }

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function checkLog(PaintingScene $scene): array
    {
        $failures = [];
        $fallback = $this->fallbacks[$scene->name] ?? null;

        if (!is_null($fallback) && !$this->log->logged($fallback['log'])) {
            $failures[] = "[{$scene->name}] declares a fallback, but nothing logged '{$fallback['log']}'";
        }

        if (is_null($fallback)) {
            foreach ($this->log->warnings() as $warning) {
                $failures[] = "[{$scene->name}] logged '{$warning}' but declares no fallback";
            }
        }

        return $failures;
    }

    private function expected(PaintingScene $scene, SamplePoint $point): int
    {
        $fallback = $this->fallbacks[$scene->name] ?? null;

        if (
            !is_null($fallback)
            && !is_null($point->fallback_argb)
            && (is_null($fallback['points']) || ($fallback['points'])($point))
        ) {
            return $point->fallback_argb;
        }

        $library = $this->library_results[$scene->name] ?? null;

        return (is_null($library) ? null : $library($point)) ?? $point->expected_argb;
    }
}
