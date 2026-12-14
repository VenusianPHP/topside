<?php

namespace Surface\Images;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Images\ImageBridge;
use Surface\Contracts\Images\DecodedImage;

/**
 * The application's images, asked for statically by path: each is decoded once by the library
 * config.images.default names, and kept until close() lets them all go and takes the library
 * offline.
 */
class Images
{
    private static ?self $instance = null;

    /** @var array<string, DecodedImage> the images handed out, by the path asked for */
    private array $images = [];

    // Private constructor prevents direct instantiation via `new`
    private function __construct(
        public readonly FrameworkCore $app
    ) {}

    /**
     * Brings the image library config.images.default names online, and answers whether it is. With no
     * image library configured, nothing is brought online and nothing is logged: the application
     * decodes no images. A library no package registered, or one that will not come online, is logged.
     */
    public static function open(): bool
    {
        return !is_null(self::$instance?->bridge());
    }

    /**
     * The image at $path, decoded once by the configured library; null when no image library is
     * configured or online, the file is not there, the library refuses it, or Images was not
     * initialized with $app.
     */
    public static function image(string $path): ?DecodedImage
    {
        $results = null;
        $instance = self::$instance;

        if (isset($instance?->images[$path])) {
            $results = $instance->images[$path];
        } elseif (!is_null($instance)) {
            $results = $instance->bridge()?->image($path);

            if (!is_null($results)) {
                $instance->images[$path] = $results;
            }
        }

        return $results;
    }

    /**
     * Releases every image handed out, then takes the library offline.
     */
    public static function close(): void
    {
        $instance = self::$instance;

        if (!is_null($instance)) {
            foreach ($instance->images as $image) {
                $image->release();
            }

            $instance->images = [];
            $library = $instance->app['config']['images.default'] ?? null;
            $bridge = is_null($library) ? null : $instance->app->make(ImageBridgeRepository::class)->bridge($library);

            if ($bridge?->online()) {
                $bridge->takeOffline();
            }
        }
    }

    public static function make(FrameworkCore $app): Images
    {
        self::$instance = new self($app);

        return self::$instance;
    }

    /**
     * The bridge of the library config.images.default names, online; null when it names none, and
     * null with the reason logged when no package registered it or it will not come online.
     */
    private function bridge(): ?ImageBridge
    {
        $library = $this->app['config']['images.default'] ?? null;
        $results = is_null($library) ? null : $this->app->make(ImageBridgeRepository::class)->bridge($library);

        if (!is_null($library) && is_null($results)) {
            $this->logFailure("No image was decoded: image library [{$library}] is named in config.images.default, and no package registered it.");
        } elseif (!is_null($results) && !$results->online() && !$results->bringOnline()) {
            $this->logFailure("No image was decoded: image library [{$library}] did not come online.");
            $results = null;
        }

        return $results;
    }

    private function logFailure(string $message): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message);
        }
    }
}
