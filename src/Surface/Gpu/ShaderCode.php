<?php

namespace Surface\Gpu;

use InvalidArgumentException;
use Surface\Contracts\Gpu\ShaderStage;

/**
 * A shader as it is handed to a device: its stage, how many numbered texture slots and uniform-block slots it uses,
 * and its source once for each language, keyed by the language's name. The names are the drivers'.
 */
readonly class ShaderCode
{
    /** @var array<string, ShaderSource> */
    public array $sources;

    /**
     * @param array<string, ShaderSource> $sources
     *
     * @throws InvalidArgumentException When a count is below 0, or the sources are empty or anything but ShaderSource
     *                                  keyed by a language name.
     */
    public function __construct(
        public ShaderStage $stage,
        public int $textureSlots,
        public int $uniformSlots,
        array $sources,
    ) {
        if ($textureSlots < 0 || $uniformSlots < 0) {
            throw new InvalidArgumentException("A shader uses 0 slots or more, got {$textureSlots} texture slots and {$uniformSlots} uniform-block slots.");
        }
        if ($sources === []) {
            throw new InvalidArgumentException('A shader has its source in at least one language.');
        }
        foreach ($sources as $language => $source) {
            if (! is_string($language) || $language === '' || ! $source instanceof ShaderSource) {
                throw new InvalidArgumentException('A shader\'s sources are ShaderSource, keyed by the language\'s name.');
            }
        }
        $this->sources = $sources;
    }

    /** @return list<string> the languages the source is given in */
    public function languages(): array
    {
        return array_keys($this->sources);
    }
}
