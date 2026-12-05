<?php

namespace Surface\Typography;

use Closure;
use Surface\Contracts\NutsAndBolts\GlyphRun;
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
 * Typography::set(): text found, shaped and set, over the drivers the managers give. It works in stretches, lines and
 * glyphs it has not seen before, never in the glyphs of a run, in words or in break points: the typesetter reads and
 * writes glyph memory, the line breaker writes break points and the orderer works out directions.
 *
 * A text's paragraphs end at "\n", and "\r" is dropped. A paragraph's stretches of one direction and one script are
 * shaped with the font's face, each as a range of the paragraph; a range the face lacks is shaped again with the
 * first face the catalog has for its first character that lacks nothing of it and has the font's size, and the rest
 * of the stretch is shaped again around it, so no two runs hold the same byte. Lines are fitted in the order of the
 * text, then each is ordered for drawing. A shaped paragraph is kept by its text, font, language and direction, the
 * least recently used out first, so setting it again at another width shapes nothing.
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
        if (preg_match('//u', $text) !== 1) {
            throw new TypographyException('A text to set is UTF-8.');
        }
        if (! is_null($width) && (! is_finite($width) || $width <= 0.0)) {
            throw new TypographyException("A width to set text in is a finite number above 0, got {$width}.");
        }
        [$catalog, $shaper, $faces, $typesetter, $breaker, $orderer] = ($this->drivers)();

        $source = $font->source ?? $catalog->match($font->request, $font->size);
        $face = $this->face($faces, $source);
        $sizes = $face->sizes();
        if ($sizes !== [] && ! in_array($font->size, $sizes, true)) {
            throw new TypographyException("The face {$source->key()} has the sizes ".implode(', ', $sizes).", not {$font->size}.");
        }
        $drivers = implode(',', array_map(spl_object_id(...), [$catalog, $shaper, $faces, $typesetter, $breaker, $orderer]));

        $lines = [];
        foreach (explode("\n", str_replace("\r", '', $text)) as $paragraph) {
            $key = implode("\0", [$drivers, $font->key(), $language, $direction->value, $paragraph]);
            $shaped = $this->kept[$key] ?? $this->shapeParagraph($paragraph, $font, $face, $language, $direction, $catalog, $shaper, $faces, $typesetter, $breaker, $orderer);
            unset($this->kept[$key]);
            $this->kept[$key] = $shaped;
            if (count($this->kept) > $this->keep) {
                unset($this->kept[array_key_first($this->kept)]);
            }
            array_push($lines, ...$this->lines($shaped, $typesetter, $face, $direction, $width));
        }

        return $this->place($lines, $font->size, $typesetter, $width, $alignment, $direction);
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
     * The paragraph's stretches shaped, the ranges the font's face lacks shaped with faces that have them, and where
     * its lines may end.
     */
    private function shapeParagraph(
        string $paragraph,
        Font $font,
        FontFace $face,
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
        foreach ($ordered->stretches() as [$from, $to, $stretchDirection, $script]) {
            $run = $shaper->shape($paragraph, $from, $to, $face->source(), $font->size, $stretchDirection, $script, $language);
            $missing = $typesetter->missing($run);
            if ($missing === []) {
                $pieces[] = new ShapedPiece($run, $face, $stretchDirection);
                continue;
            }
            $at = $from;
            foreach ($missing as [$lackFrom, $lackTo]) {
                $fallback = $this->fallback($paragraph, $lackFrom, $lackTo, $font, $face, $stretchDirection, $script, $language, $catalog, $shaper, $faces, $typesetter);
                if (is_null($fallback)) {
                    continue;
                }
                if ($at < $lackFrom) {
                    $pieces[] = new ShapedPiece($shaper->shape($paragraph, $at, $lackFrom, $face->source(), $font->size, $stretchDirection, $script, $language), $face, $stretchDirection);
                }
                $pieces[] = $fallback;
                $at = $lackTo;
            }
            if ($at === $from) {
                $pieces[] = new ShapedPiece($run, $face, $stretchDirection);
            } elseif ($at < $to) {
                $pieces[] = new ShapedPiece($shaper->shape($paragraph, $at, $to, $face->source(), $font->size, $stretchDirection, $script, $language), $face, $stretchDirection);
            }
        }
        $breaks = $typesetter->breakMemory(strlen($paragraph));
        $values = $breaker->breaks($paragraph, $language, $breaks);

        return new ShapedParagraph($paragraph, $pieces, $ordered, $breaks, $values);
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
                return new ShapedPiece($run, $candidate, $direction);
            }
        }

        return null;
    }

    /**
     * The paragraph's lines at the width: each line's pieces in the order they are drawn, with the bytes of each and
     * how far they advance, and how far its hanging end advances.
     *
     * @return list<array{list<array{ShapedPiece, int, int, float}>, float, float, list<FontFace>}> each line's pieces,
     *                                                                                             its width without its
     *                                                                                             hanging end, that end's
     *                                                                                             width, and its faces
     */
    private function lines(ShapedParagraph $shaped, Typesetter $typesetter, FontFace $face, TextDirection $direction, ?float $width): array
    {
        $length = strlen($shaped->text);
        if ($length === 0) {
            return [[[], 0.0, 0.0, [$face]]];
        }
        $ends = $typesetter->fit($shaped->text, array_map(static fn (ShapedPiece $piece) => $piece->run, $shaped->pieces), $shaped->breaks, $shaped->values, $width ?? INF);

        $lines = [];
        $start = 0;
        foreach ($ends as $end) {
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
                    $a = max($from, $piece->from());
                    $b = min($to, $piece->to());
                    $advance = $typesetter->advance($piece->run, $a, $b);
                    $drawn[] = [$piece, $a, $b, $advance];
                    $total += $advance;
                    if ($b > $hang) {
                        $hanging += $typesetter->advance($piece->run, max($a, $hang), $b);
                    }
                    $faces[spl_object_id($piece->face)] = $piece->face;
                }
            }
            $lines[] = [$drawn, $total - $hanging, $hanging, $faces === [] ? [$face] : array_values($faces)];
            $start = $end;
        }

        return $lines;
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
     * @param list<array{list<array{ShapedPiece, int, int, float}>, float, float, list<FontFace>}> $lines
     */
    private function place(array $lines, float $size, Typesetter $typesetter, ?float $width, ?TextAlignment $alignment, TextDirection $direction): TypesetText
    {
        $box = $width ?? max(array_map(static fn (array $line): float => $line[1], $lines));
        $alignment ??= $direction === TextDirection::RIGHT_TO_LEFT ? TextAlignment::RIGHT : TextAlignment::LEFT;
        $metrics = [];
        $set = [];
        $top = 0.0;
        foreach ($lines as [$drawn, $content, $hanging, $faces]) {
            $ascent = 0.0;
            $below = 0.0;
            foreach ($faces as $face) {
                /** @var FaceMetrics $m */
                $m = $metrics[spl_object_id($face)] ??= $face->metrics($size);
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
            $runs = [];
            foreach ($drawn as [$piece, $from, $to, $advance]) {
                $run = $typesetter->place($piece->run, $from, $to, $piece->face, $size, $x, $baseline);
                $this->keepNewGlyphs($typesetter, $piece->face, $run, $size);
                $runs[] = $run;
                $x += $advance;
            }
            $set[] = new TypesetLine($top, $baseline, $ascent + $below, $left, $content, $runs);
            $top += $ascent + $below;
        }

        return new TypesetText($set, $box, $top);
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
