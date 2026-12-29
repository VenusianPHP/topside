<?php

namespace Surface\Pacing;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Pacing\FrameSource;
use Surface\Contracts\Pacing\FrameSourceDriver;

/**
 * Frame pacing, asked for statically: the source that says when to draw a frame for a window, or for
 * the application's display when it has no window.
 */
class Pacing
{
    private static ?self $instance = null;

    /** @var array<string, FrameSource> the sources handed out, by window; '' for the application's display */
    private array $sources = [];

    private function __construct(
        public readonly FrameworkCore $app,
    ) {}

    /**
     * The frame source for a window, the same one each time it is asked for, with config.pacing.limit
     * set on it as it is made. Null when Pacing was not initialized, when config.pacing.default names
     * no driver, and when it names one no package added, which is logged.
     */
    public static function source(?string $window = null): ?FrameSource
    {
        $instance = self::$instance;

        if (is_null($instance)) {
            return null;
        }

        $key = $window ?? '';

        if (!isset($instance->sources[$key])) {
            $manager = $instance->app->get(FrameSourceManager::class);
            $named = $manager->getDefaultDriver();

            if (is_null($named)) {
                return null;
            }

            $driver = $manager->registered($named) ? $manager->driver($named) : null;

            if (!($driver instanceof FrameSourceDriver)) {
                if ($instance->app->has('log')) {
                    $instance->app->make('log')->warning("There is no frame source: config.pacing.default names [{$named}], and no package added a frame source driver of that name.");
                }

                return null;
            }

            $source = $driver->source($window);
            $limit = $instance->app['config']['pacing.limit'] ?? null;
            $source->limit(is_numeric($limit) ? (float) $limit : null);
            $instance->sources[$key] = $source;
        }

        return $instance->sources[$key];
    }

    /**
     * Stops every source that was handed out.
     */
    public static function close(): void
    {
        foreach (self::$instance?->sources ?? [] as $source) {
            $source->stop();
        }

        if (!is_null(self::$instance)) {
            self::$instance->sources = [];
        }
    }

    public static function make(FrameworkCore $app): Pacing
    {
        self::$instance = new self($app);

        return self::$instance;
    }
}
