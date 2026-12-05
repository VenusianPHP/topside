<?php

namespace Surface\NutsAndBolts;

use Surface\Contracts\Typography\TypographyException;

/**
 * One face in one font file: the file's path, the face's index in it (0 unless the file is a collection), and for a
 * variable font the instance drawn, as its variation coordinates. Every driver opens a source by itself, so a face
 * one driver found is shaped and drawn by others.
 *
 * Variations are OpenType axis tags and their values in the axis's own units ('wght' 200, 'wdth' 100), held sorted by
 * tag. None means the font's default instance.
 */
readonly class FontSource
{
    /** @var array<string, float> axis tag => value, sorted by tag */
    public array $variations;

    /**
     * @param array<string, int|float> $variations axis tag => value
     *
     * @throws TypographyException When the path is empty, the index negative, an axis tag not four printable ASCII
     *                             characters, or a value not finite.
     */
    public function __construct(
        public string $path,
        public int $index = 0,
        array $variations = [],
    ) {
        if ($path === '') {
            throw new TypographyException('A font source names a file.');
        }
        if ($index < 0) {
            throw new TypographyException("A font source's face index is 0 or more, got {$index}.");
        }
        $coordinates = [];
        foreach ($variations as $tag => $value) {
            if (preg_match('/^[\x20-\x7E]{4}$/', (string) $tag) !== 1) {
                throw new TypographyException(sprintf("A variation axis is a four-character OpenType tag, got '%s'.", $tag));
            }
            if (! is_finite((float) $value)) {
                throw new TypographyException("The variation '{$tag}' is a finite number.");
            }
            $coordinates[(string) $tag] = (float) $value;
        }
        ksort($coordinates, SORT_STRING);
        $this->variations = $coordinates;
    }

    /** The file and face, and the coordinates when there are any: 'path#0', 'path#0@wdth=100,wght=200'. */
    public function key(): string
    {
        $key = "{$this->path}#{$this->index}";
        if ($this->variations === []) {
            return $key;
        }

        return $key.'@'.implode(',', array_map(
            static fn (string $tag, float $value): string => "{$tag}={$value}",
            array_keys($this->variations),
            $this->variations,
        ));
    }
}
