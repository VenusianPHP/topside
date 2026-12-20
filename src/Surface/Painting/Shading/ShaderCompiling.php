<?php

namespace Surface\Painting\Shading;

use WeakMap;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;

/**
 * Shader compiling, asked for statically: a painter asks for a shader's stage in the language it
 * reads. A source its owner wrote by hand for that language is answered as it is. Otherwise the
 * portable source is compiled by the drivers config.painting.compilers names: one that does it in
 * one go before a chain of two, a chain of two before one of three, and among equals the one named
 * first. A source is compiled once for each language and kept while its shader is, and what it
 * compiled to is kept in the folder config.painting.shader-cache names for the next boot.
 */
class ShaderCompiling
{
    private static ?self $instance = null;

    /** @var array<string, list<ShaderCompileStep>|null> by the two languages' names */
    private array $routes = [];

    /** @var list<ShaderCompileStep>|null every conversion that may be used, in config's order */
    private ?array $steps = null;

    private ?ShaderCache $cache = null;

    /** @var WeakMap<ShaderSource, array<string, ShaderSource|null>> what each source compiled to, by language */
    private WeakMap $compiled;

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {
        $this->compiled = new WeakMap();
    }

    /**
     * Whether a source in $from can be had in $to, as it is or compiled.
     */
    public static function reaches(string $from, string $to): bool
    {
        return ($from === $to) || !is_null(self::$instance?->route($from, $to));
    }

    /**
     * The shader's stage in $language: the hand-written one, the portable one as it is when it is in
     * that language already, or the portable one compiled. Null, with the reason logged, when the
     * shader has no source for the stage, no driver reaches the language, or a compiler refused.
     */
    public static function source(Shader $shader, string $language, ShaderStage $stage): ?ShaderSource
    {
        $results = $shader->written($language, $stage);
        $portable = $shader->portable($stage);

        if (is_null($results) && is_null($portable)) {
            self::$instance?->logFailure("Shader [{$shader->name}] has no {$stage->value} source for [{$language}]: it ships none written for it and no portable one.");
        } elseif (is_null($results)) {
            $results = self::compile($portable, $language);
        }

        return $results;
    }

    /**
     * The source in $to. Null, with the reason logged the first time, when no driver and no chain of
     * three or fewer gets there, or a compiler on the way refused.
     */
    public static function compile(ShaderSource $source, string $to): ?ShaderSource
    {
        $instance = self::$instance;
        $results = ($source->language === $to) ? $source : null;

        if (is_null($results) && !is_null($instance)) {
            $kept = $instance->compiled[$source] ?? [];

            if (!array_key_exists($to, $kept)) {
                $kept[$to] = $instance->run($source, $to);
                $instance->compiled[$source] = $kept;
            }

            $results = $kept[$to];
        }

        return $results;
    }

    /**
     * Has every driver that was used let its library go.
     */
    public static function close(): void
    {
        $instance = self::$instance;

        if (!is_null($instance)) {
            foreach ($instance->app->get(ShaderCompilerManager::class)->getDrivers() as $driver) {
                $driver->release();
            }

            $instance->routes = [];
            $instance->steps = null;
            $instance->cache = null;
            $instance->compiled = new WeakMap();
        }
    }

    public static function make(FrameworkCore $app): ShaderCompiling
    {
        self::$instance = new self($app);

        return self::$instance;
    }

    private function run(ShaderSource $source, string $to): ?ShaderSource
    {
        $steps = $this->route($source->language, $to) ?? [];
        $kept_as = $this->cache()->name($source, $to, $steps);
        $results = is_null($kept_as) ? null : $this->cache()->read($kept_as);

        if (!is_null($results)) {
            return $results;
        }

        $results = $source;

        foreach ($steps as $step) {
            $compiled = $step->compiler->compile($results, $step->conversion->to);

            if (is_null($compiled)) {
                $said = $step->compiler->refusal();
                $this->logFailure(
                    "Shader compiler [{$step->driver}] refused a {$source->stage->value} source from [{$step->conversion->from}] to [{$step->conversion->to}]".(is_null($said) ? '.' : ": {$said}"),
                );

                return null;
            }

            $results = $compiled;
        }

        if ($results->language !== $to) {
            return null;
        }

        if (!is_null($kept_as)) {
            $this->cache()->write($kept_as, $results);
        }

        return $results;
    }

    private function cache(): ShaderCache
    {
        return $this->cache ??= new ShaderCache($this->app['config']['painting.shader-cache'] ?? null, $this->logFailure(...));
    }

    /**
     * @return non-empty-list<ShaderCompileStep>|null
     */
    private function route(string $from, string $to): ?array
    {
        $pair = "{$from}:{$to}";

        if (!array_key_exists($pair, $this->routes)) {
            $steps = null;

            for ($length = 1; $length <= 3 && is_null($steps); $length++) {
                $steps = $this->chain($from, $to, $length, [$from]);
            }

            $this->routes[$pair] = $steps;

            if (is_null($steps)) {
                $drivers = implode(', ', $this->app['config']['painting.compilers'] ?? []);
                $this->logFailure("A shader in [{$from}] cannot be had in [{$to}]: no driver config.painting.compilers names compiles it, alone or in a chain. It names [{$drivers}].");
            }
        }

        return $this->routes[$pair];
    }

    /**
     * The first chain of exactly $length steps that passes through no language twice.
     *
     * @param list<string> $passed
     * @return non-empty-list<ShaderCompileStep>|null
     */
    private function chain(string $from, string $to, int $length, array $passed): ?array
    {
        foreach ($this->steps() as $step) {
            $next = $step->conversion->to;

            if ($step->conversion->from !== $from) {
                continue;
            }

            if ($length === 1) {
                if ($next === $to) {
                    return [$step];
                }

                continue;
            }

            if (in_array($next, $passed, true)) {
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
     * @return list<ShaderCompileStep>
     */
    private function steps(): array
    {
        if (is_null($this->steps)) {
            $compilers = $this->app->get(ShaderCompilerManager::class);
            $this->steps = [];

            foreach ($this->app['config']['painting.compilers'] ?? [] as $name) {
                if (!$compilers->registered($name)) {
                    $this->logFailure("Shader compiler [{$name}] is named in config.painting.compilers, and no package added a driver of that name.");

                    continue;
                }

                $compiler = $compilers->driver($name);

                foreach ($compiler->conversions() as $conversion) {
                    $this->steps[] = new ShaderCompileStep($name, $compiler, $conversion);
                }
            }
        }

        return $this->steps;
    }

    private function logFailure(string $message): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message);
        }
    }
}
