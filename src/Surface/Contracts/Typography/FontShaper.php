<?php

namespace Surface\Contracts\Typography;

use Surface\NutsAndBolts\FontSource;

/** Turns a stretch of a paragraph, of one direction and one script, into the glyphs of one face, with their advances. */
interface FontShaper
{
    /**
     * The bytes $from up to $to of the paragraph $text as glyphs of the source at a size in drawing units. The text is
     * UTF-8 with no line breaks. The paragraph is handed whole so a shaper can read the characters either side of the
     * range where a script's own rules ask for them, as joining does; the font's lookups match within the range. Each
     * glyph's cluster is a byte of the paragraph. A script is an ISO 15924 code; with none, the shaper takes the script
     * of the first character of the range that has one, and Common when none has. A language is a BCP 47 tag.
     *
     * @throws TypographyException When the source cannot be opened.
     */
    public function shape(string $text, int $from, int $to, FontSource $source, float $size, TextDirection $direction, ?string $script, string $language): ShapedRun;
}
