<?php

namespace Surface\Fonts;

use InvalidArgumentException;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Fonts\FontLoadingDriver;

/**
 * The font loading drivers, asked for statically by library name.
 */
class FontLoading
{
    private static ?self $instance = null;

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {}

    /**
     * The driver of the library named $name, online; null when no package added a driver of that
     * name, its library cannot come online, or FontLoading was not initialized with $app.
     */
    public static function driver(string $name): ?FontLoadingDriver
    {
        $results = null;
        $app = self::$instance?->app;

        if (!is_null($app)) {
            try {
                $driver = $app->get(FontLoadingManager::class)->driver($name);

                if ($driver->online() || $driver->bringOnline()) {
                    $results = $driver;
                }
            } catch (InvalidArgumentException) {
                if ($app->has('log')) {
                    $app->make('log')->warning("Font loading driver [{$name}] was asked for, but no package has added a driver of that name.");
                }
            }
        }

        return $results;
    }

    public static function make(FrameworkCore $app): FontLoading
    {
        self::$instance = new self($app);

        return self::$instance;
    }
}
