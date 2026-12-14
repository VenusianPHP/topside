<?php

namespace Surface\Fonts;

use InvalidArgumentException;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Fonts\FontFinderDriver;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * The application's fonts by the names config.fonts.fonts gives them, each one a file on this
 * machine and a face in it.
 */
class FontRepository
{
    /** @var array<string, FontSource> */
    protected array $fonts = [];

    /**
     * The font finder load() brought online, kept until load() has asked it for the last font.
     */
    protected ?FontFinderDriver $asking = null;

    public function __construct(
        protected FrameworkCore $app,
        protected FontFileFinder $files,
        protected FontFinderManager $finders,
    ) {}

    /**
     * Finds the file of every font the configuration lists, and answers how many were found.
     *
     * A font the application ships is found in its own font folders. One it does not ship is
     * asked of the system by name, through the configured font finder; no other font on the
     * machine is looked at.
     */
    public function load(): int
    {
        $this->fonts = [];

        foreach (($this->app['config']['fonts.fonts'] ?? []) as $name => $font) {
            $source = $this->locate((string) $name, is_array($font) ? $font : []);

            if (!is_null($source)) {
                $this->fonts[(string) $name] = $source;
            }
        }

        // The finder's catalogue is of no use once the listed fonts are found, so it is let go.
        if (!is_null($this->asking)) {
            $this->asking->takeOffline();
            $this->asking = null;
        }

        return count($this->fonts);
    }

    /**
     * The file and face of the font named $name; null when the configuration does not list it or
     * no file was found for it.
     */
    public function font(string $name): ?FontSource
    {
        $results = $this->fonts[$name] ?? null;

        if (is_null($results)) {
            $this->logFailure("Font [{$name}] is not loaded: config.fonts.fonts has no font of that name with a file on this machine.");
        }

        return $results;
    }

    public function has(string $name): bool
    {
        return isset($this->fonts[$name]);
    }

    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_keys($this->fonts);
    }

    /**
     * The file and face of every font found, by the name config gives it.
     *
     * @return array<string, FontSource>
     */
    public function sources(): array
    {
        return $this->fonts;
    }

    /**
     * @param array<string, mixed> $font
     */
    protected function locate(string $name, array $font): ?FontSource
    {
        $file = is_string($font['file'] ?? null) ? $font['file'] : '';
        $path = $this->files->find($file);

        return is_null($path)
            ? $this->installed($name, is_string($font['family'] ?? null) ? $font['family'] : $name, $file)
            : new FontSource($path, max(0, (int) ($font['face'] ?? 0)));
    }

    /**
     * The system's font for $family, for a font the application does not ship.
     */
    protected function installed(string $name, string $family, string $file): ?FontSource
    {
        $results = null;
        $missing = $file === '' ? 'it names no file' : "its file [{$file}] is not in the application's font folders";
        $finder = $this->finder();

        if (is_null($finder)) {
            $this->logFailure("Font [{$name}] was not loaded: {$missing}, and no font finder is online to ask the system for [{$family}].");
        } else {
            $found = $finder->find($family);

            if (is_null($found)) {
                $this->logFailure("Font [{$name}] was not loaded: {$missing}, and the system has no font for [{$family}].");
            } else {
                $results = $found->source;

                if ($found->stands_in) {
                    $this->logFailure("Font [{$name}]: the system has no [{$family}], so its [{$found->family}] at [{$results->file}] stands in for it.");
                }
            }
        }

        return $results;
    }

    /**
     * The configured font finder, brought online the first time a font has to be asked of the system.
     */
    protected function finder(): ?FontFinderDriver
    {
        $results = $this->asking;
        $name = $this->finders->getDefaultDriver();

        if (is_null($results) && !is_null($name)) {
            try {
                $finder = $this->finders->driver($name);

                if ($finder->online()) {
                    $results = $finder;
                } elseif ($finder->bringOnline()) {
                    $results = $this->asking = $finder;
                }
            } catch (InvalidArgumentException) {
                $this->logFailure("Font finder [{$name}] is named in config.fonts.finders.default, but no package has added a driver of that name.");
            }
        }

        return $results;
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function logFailure(string $message, array $context = []): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message, $context);
        }
    }
}
