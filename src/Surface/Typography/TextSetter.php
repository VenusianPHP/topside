<?php

namespace Surface\Typography;

use Closure;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\Toolkits\Styling\TextAlignment;
use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TextOrderer;
use Surface\Contracts\Typography\Typesetter;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FaceMetrics;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Faces\FontFaceDriver;
use WeakMap;
use WeakReference;

/**
 * Typography::set() and setStyled(): text found, shaped and set, over the drivers the managers give. It works in stretches, lines and
 * glyphs it has not seen before, never in the glyphs of a run, in words or in break points: the typesetter reads and
 * writes glyph memory, the line breaker writes break points and the orderer works out directions.
 *
 * A paragraph is a range of the text: it ends before "\r\n", "\n" or "\r", which is in no paragraph. Its stretches of
 * one direction, one script and one font are shaped with the font's face, each as a range of the paragraph; a range
 * the face lacks is shaped again with the first face the catalog has for its first character that lacks nothing of it
 * and has the font's size, and the rest of the stretch is shaped again around it, so no two runs hold the same byte.
 * Lines are fitted in the order of the text, then each is ordered for drawing, and its runs are cut where the paint
 * changes; no cut divides a cluster. A shaped paragraph is kept by its text, fonts, language and direction, the least
 * recently used out first, so setting it again at another width or in other paints shapes nothing.
 */
class TextSetter
{
    /** @var array<string, ShapedParagraph> The kept paragraphs, the least recently used first. */
    private array $kept = [];

    /** @var WeakMap<FontFaceDriver, array<string, WeakReference<FontFace>>> Each driver's faces, while something holds one. */
    private WeakMap $faces;

    /**
     * @param Closure(): array{FontCatalog, FontShaper, FontFaceDriver, Typesetter, LineBreaker, TextOrderer} $drivers
     *                                                                                                          asked each time a text is set
     * @param int $keep how many shaped paragraphs are kept
     */
    public function __construct(private readonly Closure $drivers, private readonly int $keep = 512)
    {
        $this->faces = new WeakMap();
    }

    /**
     * The text laid out, measured before anything is drawn. Its top-left is the origin. With a width, a line ends at
     * the last place it may before the width and the lines are aligned in that width; with none, a paragraph is one
     * line but where a line must end, and the lines are aligned in the widest. A line's spaces at its end take no
     * room in it.
     *
     * @param string $language a BCP 47 tag; 'und' when the text's language is not known
     * @param TextAlignment|null $alignment null for the start of a line in the paragraph's direction
     * @param TextDirection $direction the paragraphs' direction
     *
     * @throws TypographyException When the text is not UTF-8, the width is not a finite number above 0, the font's
     *                             face has fixed sizes and not the font's, or a driver refuses.
     */
    public function set(
        string $text,
        Font $font,
        string $language = 'und',
        ?float $width = null,
        ?TextAlignment $alignment = null,
        TextDirection $direction = TextDirection::LEFT_TO_RIGHT,
    ): TypesetText {
        return $this->setStyled((new StyledText($font))->add($text), $language, $width, $alignment, $direction);
    }

    /**
     * The styled text laid out as set() lays out a text of one font: its fonts and paints in the same lines, each line
     * as tall as its tallest part.
     *
     * @param string $language a BCP 47 tag; 'und' when the text's language is not known
     * @param TextAlignment|null $alignment null for the start of a line in the paragraph's direction
     * @param TextDirection $direction the paragraphs' direction
     *
     * @throws TypographyException When the width is not a finite number above 0, a font's face has fixed sizes and not
     *                             the font's, or a driver refuses.
     */
    public function setStyled(
        StyledText $text,
        string $language = 'und',
        ?float $width = null,
        ?TextAlignment $alignment = null,
        TextDirection $direction = TextDirection::LEFT_TO_RIGHT,
    ): TypesetText {
        if (! is_null($width) && (! is_finite($width) || $width <= 0.0)) {
            throw new TypographyException("A width to set text in is a finite number above 0, got {$width}.");
        }
        [$catalog, $shaper, $faces, $typesetter, $breaker, $orderer] = ($this->drivers)();

        $spans = $text->spans() === [] ? [[0, 0, $text->font, $text->paint]] : $text->spans();
        $fonts = array_map(static fn (array $span): array => [$span[0], $span[1], $span[2]], $spans);
        $paints = array_map(static fn (array $span): array => [$span[0], $span[1], $span[3]], $spans);
        $own = [];
        foreach ($fonts as [$from, $to, $font]) {
            $own[$font->key()] ??= $this->fontFace($font, $from, $to, $catalog, $faces);
        }
        $drivers = implode(',', array_map(spl_object_id(...), [$catalog, $shaper, $faces, $typesetter, $breaker, $orderer]));

        $lines = [];
        $paragraphs = [];
        $font = $paint = 0;
        foreach (preg_split('/\r\n?|\n/', $text->text(), -1, PREG_SPLIT_OFFSET_CAPTURE) as [$paragraph, $base]) {
            $ranges = self::joined(self::within($fonts, $font, $base, strlen($paragraph)));
            $key = implode("\0", [$drivers, $language, $direction->value, ...array_map(static fn (array $range): string => "{$range[0]}-{$range[1]} {$range[2]->key()}", $ranges), '', $paragraph]);
            $shaped = $this->kept[$key] ?? $this->shapeParagraph($paragraph, $ranges, $own, $language, $direction, $catalog, $shaper, $faces, $typesetter, $breaker, $orderer);
            unset($this->kept[$key]);
            $this->kept[$key] = $shaped;
            if (count($this->kept) > $this->keep) {
                unset($this->kept[array_key_first($this->kept)]);
            }
            $start = ($fonts[$font] ?? $fonts[array_key_last($fonts)])[2];
            $paragraphs[] = [$base, count($lines), $shaped];
            array_push($lines, ...$this->lines($shaped, $base, self::within($paints, $paint, $base, strlen($paragraph)), $typesetter, $own[$start->key()], $start->size, $width));
        }

        return $this->place($lines, $paragraphs, strlen($text->text()), $typesetter, $breaker, $width, $alignment, $direction);
    }

    /**
     * The face of a font of the text, whose bytes $from up to $to are the first in it.
     *
     * @throws TypographyException When the face has fixed sizes and not the font's.
     */
    private function fontFace(Font $font, int $from, int $to, FontCatalog $catalog, FontFaceDriver $faces): FontFace
    {
        $source = $font->source ?? $catalog->match($font->request, $font->size);
        $face = $this->face($faces, $source);
        $sizes = $face->sizes();
        if ($sizes !== [] && ! in_array($font->size, $sizes, true)) {
            throw new TypographyException("The face {$source->key()} has the sizes ".implode(', ', $sizes).", not {$font->size}. Bytes {$from} up to {$to} are in that font.");
        }

        return $face;
    }

    /**
     * The parts of a text's ranges that lie in a paragraph, in bytes of the paragraph. Paragraphs are asked for in the
     * order of the text: $next is the first range that ends past the one before, and is moved to the first that ends
     * past this one's first byte.
     *
     * @template T
     *
     * @param list<array{int, int, T}> $ranges
     * @return list<array{int, int, T}>
     */
    private static function within(array $ranges, int &$next, int $base, int $length): array
    {
        while (isset($ranges[$next]) && $ranges[$next][1] <= $base) {
            $next++;
        }
        $parts = [];
        for ($i = $next; isset($ranges[$i]) && $ranges[$i][0] < $base + $length; $i++) {
            $parts[] = [max(0, $ranges[$i][0] - $base), min($length, $ranges[$i][1] - $base), $ranges[$i][2]];
        }

        return $parts;
    }

    /**
     * Font ranges with neighbors of one font made one: a change of paint does not cut shaping.
     *
     * @param list<array{int, int, Font}> $ranges
     * @return list<array{int, int, Font}>
     */
    private static function joined(array $ranges): array
    {
        $joined = [];
        foreach ($ranges as $range) {
            $last = array_key_last($joined);
            if (! is_null($last) && $joined[$last][2]->key() === $range[2]->key()) {
                $joined[$last][1] = $range[1];
                continue;
            }
            $joined[] = $range;
        }

        return $joined;
    }

    /** The face of the source the driver opened last, while something holds it; else the source opened. */
    private function face(FontFaceDriver $faces, FontSource $source): FontFace
    {
        $open = $this->faces[$faces] ?? [];
        $face = ($open[$source->key()] ?? null)?->get();
        if (is_null($face)) {
            $face = $faces->face($source);
            $open = array_filter($open, static fn (WeakReference $held): bool => ! is_null($held->get()));
            $open[$source->key()] = WeakReference::create($face);
            $this->faces[$faces] = $open;
        }

        return $face;
    }

    /**
     * The paragraph's stretches cut where the font changes and shaped, the ranges a font's face lacks shaped with faces
     * that have them, and where its lines may end.
     *
     * @param list<array{int, int, Font}> $fonts the paragraph's bytes of each font, in order
     * @param array<string, FontFace> $own each font's face, by the font's key
     */
    private function shapeParagraph(
        string $paragraph,
        array $fonts,
        array $own,
        string $language,
        TextDirection $direction,
        FontCatalog $catalog,
        FontShaper $shaper,
        FontFaceDriver $faces,
        Typesetter $typesetter,
        LineBreaker $breaker,
        TextOrderer $orderer,
    ): ShapedParagraph {
        $ordered = $orderer->order($paragraph, $direction);
        $pieces = [];
        foreach (self::cut($ordered->stretches(), $fonts) as [$from, $to, $stretchDirection, $script, $font]) {
            $face = $own[$font->key()];
            $run = $shaper->shape($paragraph, $from, $to, $face->source(), $font->size, $stretchDirection, $script, $language);
            $missing = $typesetter->missing($run);
            if ($missing === []) {
                $pieces[] = new ShapedPiece($run, $face, $font->size, $stretchDirection);
                continue;
            }
            $at = $from;
            foreach ($missing as [$lackFrom, $lackTo]) {
                $fallback = $this->fallback($paragraph, $lackFrom, $lackTo, $font, $face, $stretchDirection, $script, $language, $catalog, $shaper, $faces, $typesetter);
                if (is_null($fallback)) {
                    continue;
                }
                if ($at < $lackFrom) {
                    $pieces[] = new ShapedPiece($shaper->shape($paragraph, $at, $lackFrom, $face->source(), $font->size, $stretchDirection, $script, $language), $face, $font->size, $stretchDirection);
                }
                $pieces[] = $fallback;
                $at = $lackTo;
            }
            if ($at === $from) {
                $pieces[] = new ShapedPiece($run, $face, $font->size, $stretchDirection);
            } elseif ($at < $to) {
                $pieces[] = new ShapedPiece($shaper->shape($paragraph, $at, $to, $face->source(), $font->size, $stretchDirection, $script, $language), $face, $font->size, $stretchDirection);
            }
        }
        $breaks = $typesetter->breakMemory(strlen($paragraph));
        $values = $breaker->breaks($paragraph, $language, $breaks);

        return new ShapedParagraph($paragraph, $pieces, $ordered, $breaks, $values, $language);
    }

    /**
     * The stretches cut where the font changes.
     *
     * @param list<array{int, int, TextDirection, string}> $stretches
     * @param list<array{int, int, Font}> $fonts
     * @return list<array{int, int, TextDirection, string, Font}>
     */
    private static function cut(array $stretches, array $fonts): array
    {
        $parts = [];
        $next = 0;
        foreach ($stretches as [$from, $to, $direction, $script]) {
            foreach (self::within($fonts, $next, $from, $to - $from) as [$first, $end, $font]) {
                $parts[] = [$from + $first, $from + $end, $direction, $script, $font];
            }
        }

        return $parts;
    }

    /**
     * The range shaped with the first face the catalog has for its first character, at the font's size, whose shaping
     * of the range lacks nothing and that has the font's size if it has fixed sizes; null when no face serves, and the
     * font's own face draws its missing glyph.
     */
    private function fallback(
        string $paragraph,
        int $from,
        int $to,
        Font $font,
        FontFace $face,
        TextDirection $direction,
        string $script,
        string $language,
        FontCatalog $catalog,
        FontShaper $shaper,
        FontFaceDriver $faces,
        Typesetter $typesetter,
    ): ?ShapedPiece {
        $codepoint = mb_ord(mb_substr(substr($paragraph, $from, 4), 0, 1, 'UTF-8'), 'UTF-8');
        for ($skip = 0; ! is_null($source = $catalog->covering($font->request, $font->size, $codepoint, $skip)); $skip++) {
            if ($source->key() === $face->source()->key()) {
                continue;
            }
            $candidate = $this->face($faces, $source);
            $sizes = $candidate->sizes();
            if ($sizes !== [] && ! in_array($font->size, $sizes, true)) {
                continue;
            }
            $run = $shaper->shape($paragraph, $from, $to, $source, $font->size, $direction, $script, $language);
            if ($typesetter->missing($run) === []) {
                return new ShapedPiece($run, $candidate, $font->size, $direction);
            }
        }

        return null;
    }

    /**
     * The paragraph's lines at the width: each line's parts in the order they are drawn, a part being the bytes of one
     * piece in one paint, with how far it advances. A line with no characters has the face and size given.
     *
     * @param list<array{int, int, ?Paint}> $paints the paragraph's bytes of each paint, in order
     * @return list<array{list<array{ShapedPiece, int, int, ?Paint, float}>, float, float, list<array{FontFace, float}>, int}>
     *         each line's parts, its width without its hanging end, that end's width, its faces with the size of each,
     *         and its paragraph's first byte
     */
    private function lines(ShapedParagraph $shaped, int $base, array $paints, Typesetter $typesetter, FontFace $face, float $size, ?float $width): array
    {
        $length = strlen($shaped->text);
        if ($length === 0) {
            return [[[], 0.0, 0.0, [[$face, $size]], $base]];
        }
        $ends = $typesetter->fit($shaped->text, array_map(static fn (ShapedPiece $piece) => $piece->run, $shaped->pieces), $shaped->breaks, $shaped->values, $width ?? INF);

        $lines = [];
        $cuts = [];
        $start = 0;
        foreach ($ends as $end) {
            foreach ($shaped->pieces as $piece) {
                if ($piece->to() > $end) {
                    $end = self::whole($piece, $end, $typesetter, $cuts);
                    break;
                }
            }
            // The cluster the line before ends with can hold all of this one's bytes.
            if ($end <= $start) {
                continue;
            }
            $hang = $this->hangingFrom($shaped->text, $start, $end);
            $drawn = [];
            $total = 0.0;
            $hanging = 0.0;
            $faces = [];
            foreach ($shaped->ordered->line($start, $end) as [$from, $to, $stretchDirection]) {
                $within = array_values(array_filter($shaped->pieces, static fn (ShapedPiece $piece): bool => $piece->from() < $to && $piece->to() > $from));
                if ($stretchDirection === TextDirection::RIGHT_TO_LEFT) {
                    $within = array_reverse($within);
                }
                foreach ($within as $piece) {
                    $first = self::whole($piece, max($from, $piece->from()), $typesetter, $cuts);
                    $last = self::whole($piece, min($to, $piece->to()), $typesetter, $cuts);
                    foreach (self::painted($piece, $first, $last, $paints, $typesetter, $cuts) as [$a, $b, $paint]) {
                        $advance = $typesetter->advance($piece->run, $a, $b);
                        $drawn[] = [$piece, $a, $b, $paint, $advance];
                        $total += $advance;
                        if ($b > $hang) {
                            $hanging += $typesetter->advance($piece->run, max($a, $hang), $b);
                        }
                        $faces[spl_object_id($piece->face).'@'.$piece->size] = [$piece->face, $piece->size];
                    }
                }
            }
            $lines[] = [$drawn, $total - $hanging, $hanging, $faces === [] ? [[$face, $size]] : array_values($faces), $base];
            $start = $end;
        }

        return $lines;
    }

    /**
     * Where a cut of the piece at byte $at falls, so it divides no cluster: there, or at the end of the cluster it is
     * inside. The typesetter is asked once for a byte.
     *
     * @param array<int, int> $cuts where the paragraph's cuts inside its pieces fall
     */
    private static function whole(ShapedPiece $piece, int $at, Typesetter $typesetter, array &$cuts): int
    {
        if ($at <= $piece->from() || $at >= $piece->to()) {
            return $at;
        }
        if (! isset($cuts[$at])) {
            [$first, $end] = $typesetter->cluster($piece->run, $at);
            $cuts[$at] = $first === $at ? $at : $end;
            $cuts[$cuts[$at]] = $cuts[$at];
        }

        return $cuts[$at];
    }

    /**
     * The piece's bytes $from up to $to cut where the paint changes, in the order they are drawn.
     *
     * @param list<array{int, int, ?Paint}> $paints
     * @param array<int, int> $cuts
     * @return list<array{int, int, ?Paint}>
     */
    private static function painted(ShapedPiece $piece, int $from, int $to, array $paints, Typesetter $typesetter, array &$cuts): array
    {
        $parts = [];
        $at = $from;
        foreach ($paints as [, $end, $paint]) {
            if ($at >= $to) {
                break;
            }
            if ($end <= $at) {
                continue;
            }
            $cut = $end >= $to ? $to : self::whole($piece, $end, $typesetter, $cuts);
            $last = array_key_last($parts);
            if (! is_null($last) && $parts[$last][2] === $paint) {
                $parts[$last][1] = $cut;
            } else {
                $parts[] = [$at, $cut, $paint];
            }
            $at = $cut;
        }

        return $piece->direction === TextDirection::RIGHT_TO_LEFT ? array_reverse($parts) : $parts;
    }

    /** The first byte of the line's hanging end: the characters of Typesetter::HANGING it ends with. */
    private function hangingFrom(string $text, int $from, int $to): int
    {
        $at = $to;
        while ($at > $from) {
            $first = $at - 1;
            while ($first > $from && (ord($text[$first]) & 0xC0) === 0x80) {
                $first--;
            }
            if (! in_array(mb_ord(substr($text, $first, $at - $first), 'UTF-8'), Typesetter::HANGING, true)) {
                break;
            }
            $at = $first;
        }

        return $at;
    }

    /**
     * The lines laid out: each one's box below the one before, its runs placed on its baseline in the order they are
     * drawn, aligned in the width or, with none, in the widest line.
     *
     * @param list<array{list<array{ShapedPiece, int, int, ?Paint, float}>, float, float, list<array{FontFace, float}>, int}> $lines
     * @param list<array{int, int, ShapedParagraph}> $paragraphs each one's first byte, its first line and what it is set from
     * @param int $length the text's bytes
     */
    private function place(array $lines, array $paragraphs, int $length, Typesetter $typesetter, LineBreaker $breaker, ?float $width, ?TextAlignment $alignment, TextDirection $direction): TypesetText
    {
        $box = $width ?? max(array_map(static fn (array $line): float => $line[1], $lines));
        $alignment ??= $direction === TextDirection::RIGHT_TO_LEFT ? TextAlignment::RIGHT : TextAlignment::LEFT;
        $metrics = [];
        $set = [];
        $top = 0.0;
        foreach ($lines as [$drawn, $content, $hanging, $faces, $base]) {
            $ascent = 0.0;
            $below = 0.0;
            foreach ($faces as [$face, $size]) {
                /** @var FaceMetrics $m */
                $m = $metrics[spl_object_id($face).'@'.$size] ??= $face->metrics($size);
                $ascent = max($ascent, $m->ascent);
                $below = max($below, $m->descent + $m->lineGap);
            }
            $left = match ($alignment) {
                TextAlignment::LEFT => 0.0,
                TextAlignment::RIGHT => $box - $content,
                TextAlignment::CENTER => ($box - $content) / 2.0,
            };
            // A right-to-left paragraph's hanging end lies at the left of its line, before the content.
            $x = $direction === TextDirection::RIGHT_TO_LEFT ? $left - $hanging : $left;
            $baseline = $top + $ascent;
            $placed = [];
            $first = $end = $base;
            foreach ($drawn as [$piece, $from, $to, $paint, $advance]) {
                $run = $typesetter->place($piece->run, $from, $to, $piece->face, $piece->size, $x, $baseline);
                $this->keepNewGlyphs($typesetter, $piece->face, $run, $piece->size);
                $first = $placed === [] ? $base + $from : min($first, $base + $from);
                $end = max($end, $base + $to);
                $placed[] = new PlacedRun($run, $paint, $base + $from, $base + $to, $x, $advance, $piece->direction, $piece->run, $base);
                $x += $advance;
            }
            $set[] = new TypesetLine($top, $baseline, $ascent + $below, $left, $content, $placed, $first, $end);
            $top += $ascent + $below;
        }

        return new TypesetText($set, $box, $top, new TextQueries($paragraphs, $set, $length, $top, $direction, $typesetter, $breaker));
    }

    /**
     * Asks the face for each glyph of the run the typesetter does not keep yet, once: an outline for a face with
     * outlines, else its pixels at the size.
     */
    private function keepNewGlyphs(Typesetter $typesetter, FontFace $face, GlyphRun $run, float $size): void
    {
        if ($face->outlines()) {
            foreach ($typesetter->lacking($run, null) as $glyph) {
                $outline = $face->outline($glyph);
                if (! is_null($outline)) {
                    $typesetter->keepOutline($face, $glyph, $outline);
                }
            }

            return;
        }
        foreach ($typesetter->lacking($run, $size) as $glyph) {
            $mask = $face->mask($glyph, $size);
            if (! is_null($mask)) {
                $typesetter->keepMask($face, $glyph, $size, $mask);
            }
        }
    }
}
