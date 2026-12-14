<?php

namespace Surface\Fonts;

use InvalidArgumentException;
use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Fonts\OpensFonts;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Fonts\TextSettingDriver;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * Text set for the application, asked for statically: each line is set in a font config lists, by
 * the text setting driver of the library config.painting.default names. The same driver opens those
 * fonts as the application boots, and on a painting thread or worker process as its library comes
 * online.
 */
class Text
{
    private static ?self $instance = null;

    /**
     * The fonts open() opened, by file and face.
     *
     * @var array<string, FontSource>
     */
    private array $opened = [];

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {}

    /**
     * The UTF-8 $text set on one line in the font config lists as $font, at $size; null when that
     * font is not loaded, no painting library is configured, no package added a driver for it, the
     * library refuses the text, or Text was not initialized with $app.
     */
    public static function line(string $text, string $font, float $size): ?SetLine
    {
        $results = null;
        $source = Fonts::font($font);
        $driver = is_null($source) ? null : self::driver();

        if (!is_null($driver)) {
            $results = $driver->line($text, $source, $size);
        }

        return $results;
    }

    /**
     * Opens each font in the library config.painting.default names, and answers how many are open:
     * the faces in $fonts, or every font config lists that was found. A font the library refuses is
     * logged. With no painting library configured, nothing is opened and nothing is logged: the
     * application draws no text of its own.
     *
     * @param list<FontSource>|null $fonts
     */
    public static function open(?array $fonts = null): int
    {
        $results = 0;
        $instance = self::$instance;
        $driver = is_null($instance) ? null : self::opener($instance->app);

        if (!is_null($driver)) {
            $library = $instance->app->get(TextSettingManager::class)->getDefaultDriver();

            foreach ($fonts ?? Fonts::sources() as $font) {
                $key = "{$font->file}#{$font->face_index}";

                if (isset($instance->opened[$key])) {
                    $results++;
                } elseif ($driver->open($font)) {
                    $instance->opened[$key] = $font;
                    $results++;
                } else {
                    self::logFailure($instance->app, "Font [{$font->file}] face [{$font->face_index}] was not opened: painting library [{$library}] refused it.");
                }
            }
        }

        return $results;
    }

    /**
     * Lets go of every font open() opened, so each library's font loader can go offline.
     */
    public static function close(): void
    {
        $instance = self::$instance;

        if (!is_null($instance)) {
            $driver = self::opener($instance->app);

            foreach ($instance->opened as $font) {
                $driver?->close($font);
            }

            $instance->opened = [];
        }
    }

    public static function make(FrameworkCore $app): Text
    {
        self::$instance = new self($app);

        return self::$instance;
    }

    /**
     * The driver of the library config.painting.default names; null, with the reason logged, when it
     * names none or no package added a driver of that name.
     */
    protected static function driver(): ?TextSettingDriver
    {
        $results = null;
        $app = self::$instance?->app;

        if (!is_null($app)) {
            $manager = $app->get(TextSettingManager::class);
            $name = $manager->getDefaultDriver();

            if (is_null($name)) {
                self::logFailure($app, 'Text was not set: config.painting.default names no painting library to set it.');
            } else {
                try {
                    $results = $manager->driver($name);
                } catch (InvalidArgumentException) {
                    self::logFailure($app, "Text was not set: config.painting.default names [{$name}], but no package has added a text setting driver of that name.");
                }
            }
        }

        return $results;
    }

    /**
     * The driver of the library config.painting.default names, when it opens fonts; null when config
     * names none, which is no failure, or when no package added a driver of that name, which is logged.
     */
    protected static function opener(FrameworkCore $app): ?OpensFonts
    {
        $results = null;
        $manager = $app->get(TextSettingManager::class);
        $name = $manager->getDefaultDriver();

        if (!is_null($name)) {
            try {
                $driver = $manager->driver($name);
                $results = $driver instanceof OpensFonts ? $driver : null;
            } catch (InvalidArgumentException) {
                self::logFailure($app, "Fonts were not opened: config.painting.default names [{$name}], but no package has added a text setting driver of that name.");
            }
        }

        return $results;
    }

    protected static function logFailure(FrameworkCore $app, string $message): void
    {
        if ($app->has('log')) {
            $app->make('log')->warning($message);
        }
    }
}
