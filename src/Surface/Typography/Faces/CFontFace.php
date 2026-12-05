<?php

namespace Surface\Typography\Faces;

use LetterCoverage;
use LetterFace;
use LetterOutline;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FaceMetrics;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\Typography\Drivers\C\CMemory;

/**
 * A face opened by the letters extension: metrics and outlines read in C, in 26.6 font units, filled by the non-zero
 * rule, and a face with no outlines read from its strikes, its pixels a byte each in the extension's memory.
 * CTypesetter reads its native LetterFace directly without calling PHP for each glyph.
 */
final class CFontFace implements FontFace
{
    public function __construct(
        private readonly FontSource $source,
        private readonly LetterFace $face,
    ) {}

    /** The extension's native face, for CTypesetter to pass to LetterKeep. */
    public function native(): LetterFace
    {
        return $this->face;
    }

    public function source(): FontSource
    {
        return $this->source;
    }

    public function unitsPerEm(): int
    {
        return $this->face->unitsPerEm();
    }

    public function glyphCount(): int
    {
        return $this->face->glyphCount();
    }

    public function metrics(float $size): FaceMetrics
    {
        [$ascent, $descent, $lineGap] = CMemory::read($this->source, fn (): array => $this->face->metrics($size));

        return new FaceMetrics($ascent, $descent, $lineGap);
    }

    public function sizes(): array
    {
        return $this->face->sizes();
    }

    public function outlines(): bool
    {
        return $this->face->outlines();
    }

    public function outline(int $glyph): ?OutlineMemory
    {
        if (! $this->outlines()) {
            return null;
        }
        $outline = CMemory::read($this->source, fn (): LetterOutline => $this->face->outline($glyph));

        return new OutlineMemory(
            $outline->points(),
            $outline->contours(),
            $outline->pointsAddress(),
            8,
            4,
            $outline->tagsAddress(),
            LETTER_TAG_MASK,
            LETTER_TAG_ON,
            LETTER_TAG_QUADRATIC,
            LETTER_TAG_CUBIC,
            $outline->endsAddress(),
            2,
            $outline->unit(),
            FillRule::NON_ZERO,
            $outline,
        );
    }

    public function mask(int $glyph, float $size): ?GlyphMask
    {
        if ($this->outlines()) {
            throw new TypographyException("The face {$this->source->key()} scales its outlines; it has no pixel sizes.");
        }
        $pixels = CMemory::read($this->source, fn (): ?LetterCoverage => $this->face->mask($glyph, $size));

        return is_null($pixels) ? null : CMemory::mask($pixels);
    }
}
