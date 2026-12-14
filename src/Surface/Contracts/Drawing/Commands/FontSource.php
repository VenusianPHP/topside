<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * Identifies a font face on disk together with any OpenType variation axis settings.
 */
final readonly class FontSource
{
    /**
     * @param array<string, float> $variations
     */
    public function __construct(
        public string $file,
        public int $face_index = 0,
        public array $variations = [],
    ) {}
}
