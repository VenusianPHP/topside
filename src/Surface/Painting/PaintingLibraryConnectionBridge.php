<?php

namespace Surface\Painting;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Contracts\Painting\Painter as PainterContract;

abstract class PaintingLibraryConnectionBridge implements PaintingBridge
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
     * The library that sets text for a painting library with no font engine of its own, as
     * config.painting.text names it; null when it names none.
     */
    public function textLibrary(): ?string
    {
        $named = $this->app['config']['painting.text'] ?? null;

        return (is_string($named) && ($named !== '')) ? $named : null;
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
