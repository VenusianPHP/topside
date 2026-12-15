<?php

namespace Surface\Muxing;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Drawing\PixelFormat;

/**
 * Pixel muxing, asked for statically: a surface asks for a muxer of its own when its host shows another
 * format than its painter paints, and a painter asks whether that format can be reached at all.
 */
class Muxing
{
    private static ?self $instance = null;

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {}

    /**
     * A muxer for one surface; null when Muxing was not initialized with $app.
     */
    public static function muxer(): ?SurfaceMuxer
    {
        $router = self::router();

        return is_null($router) ? null : new SurfaceMuxer($router);
    }

    /**
     * Whether pixels painted in $from can be shown by a host that reads $to, as they are or converted.
     */
    public static function reaches(PixelFormat $from, PixelFormat $to): bool
    {
        return $to->accepts($from) || !is_null(self::router()?->route($from, $to));
    }

    /**
     * Has every driver that was used let its library go.
     */
    public static function close(): void
    {
        $app = self::$instance?->app;

        if (!is_null($app)) {
            foreach ($app->get(PixelMuxerManager::class)->getDrivers() as $driver) {
                $driver->release();
            }
        }
    }

    public static function make(FrameworkCore $app): Muxing
    {
        self::$instance = new self($app);

        return self::$instance;
    }

    private static function router(): ?PixelMuxingRouter
    {
        return self::$instance?->app->get(PixelMuxingRouter::class);
    }
}
