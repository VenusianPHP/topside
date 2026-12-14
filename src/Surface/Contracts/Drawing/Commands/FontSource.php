<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * Identifies a font face on disk: its file, the face in the file, the named instance of a variable
 * face, and any OpenType variation axis settings.
 */
final readonly class FontSource
{
    /**
     * @param array<string, float> $variations
     * @param int $instance the named instance of a variable face, counted from 1 in the order the
     *                      font lists them; 0 for the face as it is
     */
    public function __construct(
        public string $file,
        public int $face_index = 0,
        public array $variations = [],
        public int $instance = 0,
    ) {}

    /**
     * The file, face and named instance as one string, the same for two sources of one face.
     */
    public function key(): string
    {
        return "{$this->file}#{$this->face_index}#{$this->instance}";
    }
}
