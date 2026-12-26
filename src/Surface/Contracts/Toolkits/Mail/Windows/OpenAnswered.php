<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

/**
 * An open dialog was answered: the files or folders picked, in the order the library gave them, or none
 * when it was cancelled. $path is the first of them, or null.
 */
final readonly class OpenAnswered
{
    /** @var list<string> */
    public array $paths;

    /**
     * @param list<string>|null $paths null for the one path, or none
     */
    public function __construct(
        public string $window,
        public ?string $path,
        ?array $paths = null,
    ) {
        $this->paths = $paths ?? (is_null($path) ? [] : [$path]);
    }
}
