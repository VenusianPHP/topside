<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\FontFace;
use Surface\NutsAndBolts\FaceMetrics;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;

/**
 * A face that holds no memory: every glyph answers the outline or the mask it is given, which by default is none, so
 * a run of it needs no memory. Its ascent, descent and line gap are parts of a size, 0.8, 0.2 and 0 unless given. It
 * counts the glyphs it is asked for.
 */
class BlankFace implements FontFace
{
    /** @var list<int> The glyphs asked for, outline or mask, in order. */
    public array $asked = [];

    /**
     * @param list<float> $sizes
     * @param array{float, float, float} $line the ascent, descent and line gap as parts of a size
     */
    public function __construct(
        private readonly FontSource $source = new FontSource('/fonts/blank.otf'),
        private readonly bool $outlines = true,
        private readonly array $sizes = [],
        private readonly ?OutlineMemory $outline = null,
        private readonly ?GlyphMask $mask = null,
        private readonly array $line = [0.8, 0.2, 0.0],
    ) {}

    public function source(): FontSource
    {
        return $this->source;
    }

    public function unitsPerEm(): int
    {
        return 1000;
    }

    public function glyphCount(): int
    {
        return 1;
    }

    public function metrics(float $size): FaceMetrics
    {
        return new FaceMetrics($this->line[0] * $size, $this->line[1] * $size, $this->line[2] * $size);
    }

    public function sizes(): array
    {
        return $this->sizes;
    }

    public function outlines(): bool
    {
        return $this->outlines;
    }

    public function outline(int $glyph): ?OutlineMemory
    {
        $this->asked[] = $glyph;

        return $this->outlines ? $this->outline : null;
    }

    public function mask(int $glyph, float $size): ?GlyphMask
    {
        $this->asked[] = $glyph;

        return $this->mask;
    }
}
