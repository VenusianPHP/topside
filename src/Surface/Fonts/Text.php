<?php

namespace Surface\Fonts;

use InvalidArgumentException;
use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Fonts\OpensFonts;
use Surface\Contracts\Fonts\SetParagraph;
use Surface\Contracts\Fonts\SetsParagraphs;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Fonts\TextSettingDriver;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * Text set for the application, asked for statically: each line or paragraph is set in a font config
 * lists, by the text setting driver config names: the painting library's own when it has one, and the
 * one config.painting.text names when it has none. The same driver opens those fonts as the application
 * boots, and on a painting thread or worker process as its library comes online.
 */
class Text
{
    private static ?self $instance = null;

    /**
     * The fonts open() opened, by file, face and named instance.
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
     * font is not loaded, config names nothing to set it, no package added a driver of that name, the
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
     * The UTF-8 $text set in the font config lists as $font, at $size, into lines no wider than
     * $width, each aligned across it as $align says; a line break in the text ends a line. Null when
     * that font is not loaded, the width is not over 0, config names nothing to set it, no package
     * added a driver of that name, its library sets no paragraphs or refuses the text, or Text was not
     * initialized with $app.
     */
    public static function paragraph(string $text, string $font, float $size, float $width, TextAlign $align = TextAlign::LEFT): ?SetParagraph
    {
        $results = null;
        $app = self::$instance?->app;
        $source = Fonts::font($font);

        if (!is_null($source) && !is_null($app) && $width <= 0.0) {
            self::logFailure($app, "Text was not set in a paragraph: its width [{$width}] is not over 0.");
        } elseif (!is_null($source)) {
            $driver = self::driver();

            if ($driver instanceof SetsParagraphs) {
                $results = $driver->paragraph($text, $source, $size, $width, $align);
            } elseif (!is_null($driver)) {
                $library = $app->get(TextSettingManager::class)->getDefaultDriver();
                self::logFailure($app, "Text was not set in a paragraph: [{$library}] sets lines only, it has no call that wraps text.");
            }
        }

        return $results;
    }

    /**
     * Opens each font in the library that sets the application's text, and answers how many are open:
     * the faces in $fonts, or every font config lists that was found. A font the library refuses is
     * logged. With none configured, nothing is opened and nothing is logged: the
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
                $key = $font->key();

                if (isset($instance->opened[$key])) {
                    $results++;
                } elseif ($driver->open($font)) {
                    $instance->opened[$key] = $font;
                    $results++;
                } else {
                    self::logFailure($instance->app, "Font [{$font->file}] face [{$font->face_index}] instance [{$font->instance}] was not opened: [{$library}], which sets the text, refused it.");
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
     * The driver that sets the application's text; null, with the reason logged, when config names none
     * or no package added a driver of that name.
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
                    self::logFailure($app, 'Text was not set: '.self::setting($app, $name)." names [{$name}], but no package has added a text setting driver of that name.");
                }
            }
        }

        return $results;
    }

    /**
     * The driver that sets the application's text, when it opens fonts; null when config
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
                self::logFailure($app, 'Fonts were not opened: '.self::setting($app, $name)." names [{$name}], but no package has added a text setting driver of that name.");
            }
        }

        return $results;
    }

    /**
     * The setting that named the driver $name.
     */
    private static function setting(FrameworkCore $app, string $name): string
    {
        return ($name === ($app['config']['painting.default'] ?? '')) ? 'config.painting.default' : 'config.painting.text';
    }

    protected static function logFailure(FrameworkCore $app, string $message): void
    {
        if ($app->has('log')) {
            $app->make('log')->warning($message);
        }
    }
}
