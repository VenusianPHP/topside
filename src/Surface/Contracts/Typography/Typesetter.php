<?php

namespace Surface\Contracts\Typography;

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\NutsAndBolts\PathMemory;

/**
 * Topside's own layout, over memory: the only place glyph memory is read or written. Every range is in bytes of the
 * text a run was shaped from, which is what a break point is.
 */
interface Typesetter
{
    /** @return list<array{int, int}> The byte ranges whose glyph is 0: characters the face lacks. */
    public function missing(ShapedRun $run): array;

    /** How far the glyphs that came from bytes $from up to $to advance, in drawing units. */
    public function advance(ShapedRun $run, int $from, int $to): float;

    /**
     * Memory of one byte for each byte of a paragraph, for a line breaker to write its break points into; it lasts as
     * long as what it answers is held.
     */
    public function breakMemory(int $length): BreakMemory;

    /**
     * Where each line of a paragraph ends, as byte offsets.
     *
     * @param list<ShapedRun> $runs The paragraph's runs, in order.
     * @return list<int>
     */
    public function fit(array $runs, BreakMemory $breaks, BreakValues $values, float $width): array;

    /** The glyphs that came from a byte range, as a run of $face at $size whose first glyph's origin is ($x, $y). */
    public function place(ShapedRun $run, int $from, int $to, FontFace $face, float $size, float $x, float $y): GlyphRun;

    /**
     * The glyph numbers of the run it keeps no outline for, or, with a size, no pixels at that size; none for a face
     * it reads natively.
     *
     * @return list<int>
     */
    public function lacking(GlyphRun $run, ?float $maskSize): array;

    /** Keeps one glyph's outline, copied into its own memory. */
    public function keepOutline(FontFace $face, int $glyph, OutlineMemory $outline): void;

    /** Keeps one glyph's pixels at a size, copied into its own memory. */
    public function keepMask(FontFace $face, int $glyph, float $size, GlyphMask $mask): void;

    /**
     * The kept outlines of the run's glyphs that are filled by $rule, each scaled to the run's size and moved to its
     * position, as one path in drawing units, y down; null when the run has none.
     */
    public function outline(GlyphRun $run, FillRule $rule): ?PathMemory;

    /** The run's glyphs as one image of coverage at a pixel scale, laid from a whole device pixel. */
    public function mask(GlyphRun $run, float $scale, MaskDepth $depth): GlyphMask;

    /** @return array{float, float, float, float}|null min x, min y, max x, max y of every glyph's ink; null for none */
    public function ink(GlyphRun $run): ?array;
}
