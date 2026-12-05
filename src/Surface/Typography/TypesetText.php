<?php

namespace Surface\Typography;

use Surface\Contracts\NutsAndBolts\GlyphRun;

/** Text laid out: its lines, and how wide and tall it is, in drawing units. It is measured before it is drawn. */
readonly class TypesetText
{
    /** @param list<TypesetLine> $lines */
    public function __construct(
        public array $lines,
        public float $width,
        public float $height,
    ) {}

    /** @return list<GlyphRun> Every line's runs, line by line. */
    public function runs(): array
    {
        return array_merge(...array_map(static fn (TypesetLine $line): array => $line->runs, $this->lines));
    }
}
