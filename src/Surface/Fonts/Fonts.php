<?php

namespace Surface\Fonts;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * The application's fonts, asked for statically: each call goes straight to the application's
 * FontRepository.
 */
class Fonts
{
    private static ?self $instance = null;

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {}

    /**
     * The file and face of the font named $name; null when the configuration does not list it, no
     * file was found for it, or Fonts was not initialized with $app.
     */
    public static function font(string $name): ?FontSource
    {
        return self::repository()?->font($name);
    }

    public static function has(string $name): bool
    {
        return self::repository()?->has($name) ?? false;
    }

    /**
     * @return array<int, string>
     */
    public static function names(): array
    {
        return self::repository()?->names() ?? [];
    }

    /**
     * The file and face of every font found, by the name config gives it.
     *
     * @return array<string, FontSource>
     */
    public static function sources(): array
    {
        return self::repository()?->sources() ?? [];
    }

    /**
     * Finds the file of every font the configuration lists, and answers how many were found.
     */
    public static function load(): int
    {
        return self::repository()?->load() ?? 0;
    }

    public static function make(FrameworkCore $app): Fonts
    {
        self::$instance = new self($app);

        return self::$instance;
    }

    protected static function repository(): ?FontRepository
    {
        return self::$instance?->app->get(FontRepository::class);
    }
}
