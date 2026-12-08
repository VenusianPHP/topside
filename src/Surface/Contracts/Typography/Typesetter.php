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
    /** The characters that hang at a line's end and take no room in it: a space, a tab and the characters that end a line. */
    public const array HANGING = [0x09, 0x0A, 0x0B, 0x0C, 0x0D, 0x20, 0x85, 0x2028, 0x2029];

    /** @return list<array{int, int}> The byte ranges whose glyph is 0: characters the face lacks. */
    public function missing(ShapedRun $run): array;

    /**
     * The first byte of the cluster that holds byte $at, and the byte after its last.
     *
     * @return array{int, int}
     *
     * @throws TypographyException When $at does not lie in the run's bytes.
     */
    public function cluster(ShapedRun $run, int $at): array;

    /** How far the glyphs that came from bytes $from up to $to advance, in drawing units. */
    public function advance(ShapedRun $run, int $from, int $to): float;

    /**
     * Memory of one byte for each byte of a paragraph, for a line breaker to write its break points into, or
     * its caret stops or word boundaries; it lasts as long as what it answers is held.
     */
    public function breakMemory(int $length): BreakMemory;

    /**
     * Where each line of a paragraph ends, as byte offsets: at the last place a line may end whose width is within
     * $width, and where one must, unless the line is past $width there and a place it may end came before. A line's
     * width leaves out the characters of HANGING it ends with.
     *
     * @param string $text The paragraph, UTF-8.
     * @param list<ShapedRun> $runs The paragraph's runs, in the order of the text, no two holding the same byte.
     * @param float $width Above 0; INF for none.
     * @return list<int>
     *
     * @throws TypographyException When the text is not UTF-8, the memory holds fewer bytes than the text, or the width
     *                             is not a number above 0.
     */
    public function fit(string $text, array $runs, BreakMemory $breaks, BreakValues $values, float $width): array;

    /**
     * How far the caret stop at byte $at lies past byte $from, along the text, in drawing units. A cluster's advance is
     * shared equally among its characters, and a byte inside a character of a cluster is taken as the character's first.
     *
     * @param BreakMemory $stops the paragraph's caret stops
     * @param int $stop the byte value that says a caret may stand after that byte
     *
     * @throws TypographyException When $from and $at are not bytes of the run with $from first, or the memory holds
     *                             fewer bytes than the run's last.
     */
    public function reach(ShapedRun $run, int $from, int $at, BreakMemory $stops, int $stop): float;

    /**
     * The caret stop nearest a point $distance past byte $from, along the text, within bytes $from up to $to, and
     * whether the point lies in the character after that stop. A character the range cuts answers its own stop, outside
     * the range.
     *
     * @return array{int, bool}
     *
     * @throws TypographyException When the bytes are not a range of the run's, $distance is not a number, or the memory
     *                             holds fewer bytes than the run's last.
     */
    public function stop(ShapedRun $run, int $from, int $to, float $distance, BreakMemory $stops, int $stop): array;

    /**
     * The caret stop at or before byte $at, the one before that, and the one after $at, each held within 0 and the
     * memory's length; or, handed a paragraph's word boundaries, the boundaries.
     *
     * @return array{int, int, int}
     *
     * @throws TypographyException When $at is not within 0 and the memory's length.
     */
    public function around(BreakMemory $stops, int $stop, int $at): array;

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
