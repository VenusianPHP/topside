<?php

namespace Surface\Images;

use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Images\ImageStatus;
use Surface\Contracts\Images\StateMachines\ImageState;
use Surface\Contracts\Images\StateMachines\ImageLoaded;
use Surface\Contracts\Images\StateMachines\ImageUnloaded;
use Surface\Contracts\Images\DecodedImage as DecodedImageContract;

/**
 * Base image keeping the state machine and the books with its bridge. A library's class decodes the
 * file into premultiplied ARGB8888 its library owns, and frees it.
 */
abstract class DecodedImage implements DecodedImageContract
{
    protected ImageState $state;

    protected bool $released = false;

    public function __construct(
        protected readonly string $path,
        protected ImagesLibraryConnectionBridge $bridge,
    ) {
        $this->state = new ImageUnloaded();
    }

    /**
     * Decodes the file, answering its size and where its pixels are; null when the library refused.
     */
    abstract protected function decode(): ?ImageLoaded;

    /**
     * Frees what decode() made.
     */
    abstract protected function free(): void;

    public function status(): ImageStatus
    {
        return $this->state->status;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function width(): int
    {
        return $this->state->width;
    }

    public function height(): int
    {
        return $this->state->height;
    }

    public function format(): PixelFormat
    {
        return PixelFormat::ARGB8888;
    }

    public function memory(): PixelMemory
    {
        return $this->state->memory;
    }

    public function load(): bool
    {
        $results = $this->state->status === ImageStatus::LOADED;

        if (!$results && !$this->released) {
            $loaded = $this->decode();

            if (is_null($loaded)) {
                $this->bridge->logFailure("Image [{$this->path}] was not decoded: its library refused it.");
            } else {
                $this->state = $loaded;
                $results = true;
            }
        }

        return $results;
    }

    public function release(): static
    {
        if ($this->state->status === ImageStatus::LOADED) {
            $this->free();
        }

        $this->state = new ImageUnloaded();
        $this->released = true;
        $this->bridge->forget($this);

        return $this;
    }
}
