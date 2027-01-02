<?php

namespace Surface\Painting;

use InvalidArgumentException;
use Surface\Fonts\TextSettingManager;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Fonts\TextSettingDriver;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Contracts\Painting\Painter as PainterContract;
use Surface\Contracts\Painting\PaintingDrawer;
use Surface\Contracts\Painting\ReadiesSurfaces;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\Shading\PresentSync;

abstract class PaintingLibraryConnectionBridge implements PaintingBridge, ReadiesSurfaces
{
    /** @var array<string, PainterContract> */
    protected array $painters = [];

    protected ?PaintingAPI $api = null;

    /**
     * Which painting libraries are online in this process, by bridge class.
     *
     * @var array<class-string<self>, bool>
     */
    private static array $occupied = [];

    public function __construct(
        protected FrameworkCore $app,
    ) {
        $this->wireAPILibrary();
    }

    abstract protected function wireAPILibrary(): void;

    abstract protected function factoryPainter(string $name): ?PainterContract;

    public function api(): PaintingAPI
    {
        return $this->api;
    }

    /**
     * The text setting driver a package added under that name; null when none did, or the application has
     * no Fonts component.
     */
    public function textSetter(string $name): ?TextSettingDriver
    {
        try {
            return $this->app->has(TextSettingManager::class)
                ? $this->app->make(TextSettingManager::class)->driver($name)
                : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Whether the application asked for depth: config.painting.depth. A painter's targets then carry a
     * depth attachment, where its library has one.
     */
    public function asksForDepth(): bool
    {
        return $this->app->has('config') && (bool) ($this->app['config']['painting.depth'] ?? false);
    }

    /**
     * How config asks a painter on a surface to show its frames: config.painting.sync. Synced, as
     * every painter has always shown them, when config names nothing or something that is no way.
     */
    public function asksForSync(): PresentSync
    {
        $named = $this->app->has('config') ? ($this->app['config']['painting.sync'] ?? null) : null;

        return PresentSync::tryFrom((string) ($named ?? PresentSync::SYNCED->value)) ?? PresentSync::SYNCED;
    }

    /**
     * A library with nothing to make on the window's thread hands its painter the window's own handle.
     */
    public function readySurface(NativeHandle $handle, SurfaceGeometry $geometry): NativeHandle
    {
        return $handle;
    }

    public function leaveSurface(NativeHandle $readied): void {}

    /**
     * The drawer a package registered by that name on this side; null when none did.
     */
    public function drawer(string $name): ?PaintingDrawer
    {
        return $this->app->has(PaintingDrawerRepository::class)
            ? $this->app->make(PaintingDrawerRepository::class)->drawer($name)
            : null;
    }

    /**
     * The bridge of another painting library the application registered, by name; null when no
     * package registered one.
     */
    public function library(string $name): ?PaintingBridge
    {
        $key = "painting-bridge:{$name}";

        return isset($this->app[$key]) ? $this->app[$key] : null;
    }

    public function online(): bool
    {
        return $this->occupied();
    }

    public function painter(string $name): ?PainterContract
    {
        $results = null;

        if (!isset($this->painters[$name])) {
            $painter = $this->factoryPainter($name);

            if (!is_null($painter)) {
                $this->painters[$name] = $results = $painter;
            }
        } else {
            $results = $this->painters[$name];
        }

        return $results;
    }

    public function leavesMainThread(): bool
    {
        return true;
    }

    public function leavesProcess(): bool
    {
        return true;
    }

    /**
     * The service providers a painting thread or worker process registers before it makes this
     * bridge, so what this library's painters ask of their application is there too.
     *
     * @return list<class-string<\Voyager\NutsAndBolts\ServiceProvider>>
     */
    public static function paintingSideProviders(): array
    {
        return [];
    }

    protected function occupied(): bool
    {
        return self::$occupied[static::class] ?? false;
    }

    protected function occupy(bool $occupied): bool
    {
        return self::$occupied[static::class] = $occupied;
    }

    /**
     * Whether any painter made by this bridge currently holds a target.
     */
    protected function paintersPrepared(): bool
    {
        $results = false;

        foreach ($this->painters as $painter) {
            if ($painter->status() !== PaintingStatus::UNPREPARED) {
                $results = true;
                break;
            }
        }

        return $results;
    }

    /**
     * Logs why the library or one of its painters refused what was asked of it.
     *
     * @param array<string, mixed> $context
     */
    public function logFailure(string $message, array $context = []): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message, $context);
        }
    }
}
