<?php

namespace Surface\Contracts\Typography;

use Surface\NutsAndBolts\FaceMetrics;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;

/**
 * One face of one font file, opened. Glyph numbers are the file's own, so every driver that opens the same source
 * agrees on them. The face is closed when nothing holds it.
 */
interface FontFace
{
    public function source(): FontSource;

    /** Font units in one em. */
    public function unitsPerEm(): int;

    public function glyphCount(): int;

    /**
     * Ascent, descent and line gap at a size, in drawing units; for a face with no outlines, those of its pixels at one
     * of sizes().
     *
     * @throws TypographyException When the size is not finite, or is not one a face with no outlines has.
     */
    public function metrics(float $size): FaceMetrics;

    /** @return list<float> The sizes, in pixels, of a face whose glyphs are pixels; empty for a face that scales. */
    public function sizes(): array;

    /** Whether the face's glyphs are outlines. */
    public function outlines(): bool;

    /**
     * Where the glyph's outline lies, in the form a font file keeps it; null for a face with no outlines. It is lent:
     * it holds until this face is next asked for a glyph.
     */
    public function outline(int $glyph): ?OutlineMemory;

    /**
     * The glyph's coverage at a size: for a face with no outlines, its own pixels at one of sizes(), as one byte a
     * pixel, with the font's own values and the one that is full coverage; null for a glyph that draws nothing. It is
     * lent: it holds until this face is next asked for a glyph.
     *
     * @throws TypographyException When the size is not one the face has.
     */
    public function mask(int $glyph, float $size): ?GlyphMask;
}
