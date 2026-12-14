<?php

namespace Surface\Images;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Images\ImageBridge;
use Surface\Contracts\Images\DecodedImage as DecodedImageContract;

abstract class ImagesLibraryConnectionBridge implements ImageBridge
{
    /** @var array<string, DecodedImage> */
    protected array $images = [];

    protected ?ImagesAPI $api = null;

    /**
     * Which image libraries are online in this process, by bridge class.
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
     * A new, unloaded image for the resolved path.
     */
    abstract protected function factoryImage(string $path): ?DecodedImage;

    public function api(): ImagesAPI
    {
        return $this->api;
    }

    public function online(): bool
    {
        return $this->occupied();
    }

    public function image(string $path): ?DecodedImageContract
    {
        $results = null;
        $resolved = realpath($path);

        if ($resolved === false || !is_file($resolved)) {
            $this->logFailure("Image [{$path}] was not decoded: there is no file there.");
        } elseif (!$this->online()) {
            $this->logFailure("Image [{$path}] was not decoded: its library is offline.");
        } elseif (isset($this->images[$resolved])) {
            $results = $this->images[$resolved];
        } else {
            $image = $this->factoryImage($resolved);

            if (!is_null($image) && $image->load()) {
                $this->images[$resolved] = $results = $image;
            }
        }

        return $results;
    }

    /**
     * Drops a released image from the books, so its path decodes anew.
     */
    public function forget(DecodedImage $image): void
    {
        if (($this->images[$image->path()] ?? null) === $image) {
            unset($this->images[$image->path()]);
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
     * Whether any image made by this bridge still holds its pixels.
     */
    protected function imagesLoaded(): bool
    {
        return $this->images !== [];
    }

    /**
     * Logs why the library or one of its images refused what was asked of it.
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
