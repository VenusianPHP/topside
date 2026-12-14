<?php

namespace Surface\Fonts;

use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Fonts\LoadedFont as LoadedFontContract;

/**
 * Base opened font keeping its handle and the books with its loader. A library's class opens the
 * face in its library, and closes it.
 */
abstract class LoadedFont implements LoadedFontContract
{
    protected mixed $native = null;

    protected bool $released = false;

    public function __construct(
        protected readonly FontSource $source,
        protected FontLoader $loader,
    ) {}

    /**
     * Opens the face, answering the library's handle to it; null when the library refused.
     */
    abstract protected function open(): mixed;

    /**
     * Closes what open() made.
     */
    abstract protected function close(): void;

    public function source(): FontSource
    {
        return $this->source;
    }

    public function loaded(): bool
    {
        return !is_null($this->native);
    }

    public function native(): mixed
    {
        return $this->native;
    }

    public function load(): bool
    {
        $results = $this->loaded();

        if (!$results && !$this->released) {
            $this->native = $this->open();

            if (is_null($this->native)) {
                $this->loader->logFailure("Font [{$this->source->file}] face [{$this->source->face_index}] instance [{$this->source->instance}] was not loaded: its library refused it.");
            } else {
                $results = true;
            }
        }

        return $results;
    }

    public function release(): static
    {
        if ($this->loaded()) {
            $this->close();
        }

        $this->native = null;
        $this->released = true;
        $this->loader->forget($this);

        return $this;
    }
}
