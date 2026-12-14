<?php

namespace Surface\Fonts;

/**
 * Finds a font file the application ships, by name, in the application's own font folders.
 */
class FontFileFinder
{
    /** @var array<int, string> */
    protected array $paths = [];

    /**
     * @param array<int, string|null> $paths the application's font folders, in the order they are tried
     */
    public function __construct(array $paths)
    {
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                $this->paths[] = rtrim($path, '/');
            }
        }
    }

    /**
     * The path of the font file named $file, or null when it is in none of the folders.
     *
     * A name may carry folders of its own ("inter/Inter-Bold.ttf"), and a full path is taken as it is.
     */
    public function find(string $file): ?string
    {
        $results = null;

        if (str_starts_with($file, '/')) {
            $results = $this->fileAt($file);
        } elseif ($file !== '') {
            foreach ($this->paths as $path) {
                $results = $this->fileAt("{$path}/{$file}");

                if (!is_null($results)) {
                    break;
                }
            }
        }

        return $results;
    }

    protected function fileAt(string $path): ?string
    {
        $resolved = realpath($path);

        return $resolved !== false && is_file($resolved) ? $resolved : null;
    }
}
