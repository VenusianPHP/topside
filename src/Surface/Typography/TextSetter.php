<?php

namespace Surface\Typography;

use Closure;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\Typesetter;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Faces\FontFaceDriver;

/**
 * Typography::set(): text found, shaped and set, over the drivers the managers give. It works in stretches and lines
 * and in glyphs it has not seen before, never in the glyphs of a run: the typesetter reads and writes glyph memory.
 * A text is one stretch of the font's face, set on one line, left to right.
 */
class TextSetter
{
    /**
     * @param Closure(): array{FontCatalog, FontShaper, FontFaceDriver, Typesetter} $drivers asked when a text is first set
     */
    public function __construct(private readonly Closure $drivers) {}

    /**
     * The text laid out, measured before anything is drawn. Its top-left is the origin; its one line's baseline lies
     * the face's ascent below it.
     *
     * @param string $language a BCP 47 tag; 'und' when the text's language is not known
     *
     * @throws TypographyException When the text is not UTF-8, the font's face has fixed sizes and not the font's, or a
     *                             driver refuses.
     */
    public function set(string $text, Font $font, string $language = 'und'): TypesetText
    {
        if (preg_match('//u', $text) !== 1) {
            throw new TypographyException('A text to set is UTF-8.');
        }
        [$catalog, $shaper, $faces, $typesetter] = ($this->drivers)();

        $source = $font->source ?? $catalog->match($font->request);
        $face = $faces->face($source);
        $sizes = $face->sizes();
        if ($sizes !== [] && ! in_array($font->size, $sizes, true)) {
            throw new TypographyException("The face {$source->key()} has the sizes ".implode(', ', $sizes).", not {$font->size}.");
        }

        $shaped = $shaper->shape($text, 0, strlen($text), $source, $font->size, TextDirection::LEFT_TO_RIGHT, null, $language);
        $metrics = $face->metrics($font->size);
        $run = $typesetter->place($shaped, 0, strlen($text), $face, $font->size, 0.0, $metrics->ascent);
        $this->keepNewGlyphs($typesetter, $face, $run, $font->size);

        $width = $typesetter->advance($shaped, 0, strlen($text));
        $height = $metrics->ascent + $metrics->descent + $metrics->lineGap;

        return new TypesetText([new TypesetLine(0.0, $metrics->ascent, $height, 0.0, $width, [$run])], $width, $height);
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
