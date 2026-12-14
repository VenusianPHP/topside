<?php

namespace Surface\Fonts;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Fonts\FontLoadingDriver;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Fonts\LoadedFont as LoadedFontContract;

/**
 * What every font loading driver is built on: the library's calls, its online mark, the faces it
 * holds open and its log.
 */
abstract class FontLoader implements FontLoadingDriver
{
    /** @var array<string, LoadedFont> */
    protected array $fonts = [];

    protected ?FontsAPI $api = null;

    /**
     * Which font libraries are online in this process, by driver class.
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

    /**
     * A new, unopened font for the resolved file, face and named instance.
     */
    abstract protected function factoryFont(FontSource $source): ?LoadedFont;

    public function api(): FontsAPI
    {
        return $this->api;
    }

    public function online(): bool
    {
        return $this->occupied();
    }

    public function load(FontSource $source): ?LoadedFontContract
    {
        $results = null;
        $resolved = realpath($source->file);

        if ($resolved === false || !is_file($resolved)) {
            $this->logFailure("Font [{$source->file}] was not loaded: there is no file there.");
        } elseif (!$this->online()) {
            $this->logFailure("Font [{$source->file}] was not loaded: its library is offline.");
        } else {
            $resolved_source = new FontSource($resolved, $source->face_index, $source->variations, $source->instance);
            $key = $resolved_source->key();

            if (isset($this->fonts[$key])) {
                $results = $this->fonts[$key];
            } else {
                $font = $this->factoryFont($resolved_source);

                if (!is_null($font) && $font->load()) {
                    $this->fonts[$key] = $results = $font;
                }
            }
        }

        return $results;
    }

    /**
     * Drops a released font from the books, so its face opens anew.
     */
    public function forget(LoadedFont $font): void
    {
        $key = $font->source()->key();

        if (($this->fonts[$key] ?? null) === $font) {
            unset($this->fonts[$key]);
        }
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
     * Whether any font this driver opened is still open.
     */
    protected function fontsLoaded(): bool
    {
        return $this->fonts !== [];
    }

    /**
     * Logs why the library or one of its fonts refused what was asked of it.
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
