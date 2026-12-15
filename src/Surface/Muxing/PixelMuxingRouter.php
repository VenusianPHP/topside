<?php

namespace Surface\Muxing;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Muxing\PixelConverter;
use Surface\Contracts\Muxing\PixelConversion;

/**
 * Chooses the drivers that take one pixel format to another: one that does it in one go before a chain
 * of two, and a chain of two before one of three, and among equals the one config.muxing.drivers names
 * first. A choice is made once for each pair of formats and kept, so a picture never changes hands.
 */
class PixelMuxingRouter
{
    /** @var array<string, MuxingRoute|null> by the two formats' names */
    private array $routes = [];

    /** @var list<MuxingStep>|null every conversion that may be used, in config's order */
    private ?array $steps = null;

    public function __construct(
        private readonly FrameworkCore $app,
        private readonly PixelMuxerManager $muxers,
    ) {}

    /**
     * The route from pixels painted in $from to memory a host reads as $to. Null, logged the first time,
     * when no driver and no chain of three or fewer gets there.
     */
    public function route(PixelFormat $from, PixelFormat $to): ?MuxingRoute
    {
        $pair = $this->pair($from, $to);

        if (!array_key_exists($pair, $this->routes)) {
            $steps = null;

            for ($length = 1; $length <= 3 && is_null($steps); $length++) {
                $steps = $this->chain($from, $to, $length, [$from]);
            }

            $this->routes[$pair] = is_null($steps) ? null : new MuxingRoute($steps);

            if (is_null($steps)) {
                $drivers = implode(', ', $this->app['config']['muxing.drivers'] ?? []);
                $this->logFailure("Pixels in {$from->name} cannot be shown as {$to->name}: no driver config.muxing.drivers names converts them, alone or in a chain. It names [{$drivers}].");
            }
        }

        return $this->routes[$pair];
    }

    /**
     * The first chain of exactly $length steps. Nothing is passed through that holds less than $to does,
     * and no format is passed through twice.
     *
     * @param list<PixelFormat> $passed
     * @return non-empty-list<MuxingStep>|null
     */
    private function chain(PixelFormat $from, PixelFormat $to, int $length, array $passed): ?array
    {
        foreach ($this->steps() as $step) {
            $next = $step->conversion->to;

            if (!$step->conversion->from->accepts($from)) {
                continue;
            }

            if ($length === 1) {
                if ($to->accepts($next)) {
                    return [$step];
                }

                continue;
            }

            if (in_array($next, $passed, true) || $next->colorBits() < $to->colorBits() || ($to->hasAlpha() && !$next->hasAlpha())) {
                continue;
            }

            $rest = $this->chain($next, $to, $length - 1, [...$passed, $next]);

            if (!is_null($rest)) {
                return [$step, ...$rest];
            }
        }

        return null;
    }

    /**
     * @return list<MuxingStep>
     */
    private function steps(): array
    {
        if (is_null($this->steps)) {
            $converters = $this->converters();
            $pins = $this->pins($converters);
            $this->steps = [];

            foreach ($converters as $name => $converter) {
                foreach ($converter->conversions() as $conversion) {
                    $pinned = $pins[$this->pair($conversion->from, $conversion->to)] ?? $name;

                    if ($pinned === $name) {
                        $this->steps[] = new MuxingStep($name, $converter, $conversion);
                    }
                }
            }
        }

        return $this->steps;
    }

    /**
     * @return array<string, PixelConverter>
     */
    private function converters(): array
    {
        $results = [];

        foreach ($this->app['config']['muxing.drivers'] ?? [] as $name) {
            if ($this->muxers->registered($name)) {
                $results[$name] = $this->muxers->driver($name);
            } else {
                $this->logFailure("Pixel muxer [{$name}] is named in config.muxing.drivers, and no package added a driver of that name.");
            }
        }

        return $results;
    }

    /**
     * The driver config.muxing.routes names for each pair of formats, where that driver converts it.
     *
     * @param array<string, PixelConverter> $converters
     * @return array<string, string>
     */
    private function pins(array $converters): array
    {
        $results = [];

        foreach ($this->app['config']['muxing.routes'] ?? [] as $pair => $name) {
            $converts = isset($converters[$name]) && array_any(
                $converters[$name]->conversions(),
                fn (PixelConversion $conversion) => $this->pair($conversion->from, $conversion->to) === $pair,
            );

            if ($converts) {
                $results[$pair] = $name;
            } else {
                $this->logFailure("Pixel muxer [{$name}] is named for [{$pair}] in config.muxing.routes, and is not a driver config.muxing.drivers names that converts it.");
            }
        }

        return $results;
    }

    private function pair(PixelFormat $from, PixelFormat $to): string
    {
        return "{$from->name}:{$to->name}";
    }

    private function logFailure(string $message): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message);
        }
    }
}
