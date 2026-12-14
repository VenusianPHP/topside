<?php

namespace Surface\Fonts;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Fonts\FontFinderDriver;

/**
 * What every font finder driver is built on: the library's calls, its online mark and its log.
 */
abstract class FontFinder implements FontFinderDriver
{
    protected ?FontsAPI $api = null;

    /**
     * Which font finders are online in this process, by driver class.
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

    public function api(): FontsAPI
    {
        return $this->api;
    }

    public function online(): bool
    {
        return $this->occupied();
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
     * Logs why the library refused what was asked of it.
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
