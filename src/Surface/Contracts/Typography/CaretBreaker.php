<?php

namespace Surface\Contracts\Typography;

use Surface\NutsAndBolts\BreakMemory;

/** Finds where a caret may stand in a text and where its words end, by Unicode's grapheme cluster and word boundaries. */
interface CaretBreaker
{
    /**
     * Writes one byte for each byte of the UTF-8 text into memory the typesetter made, and answers the byte value
     * that says a caret may stand after that byte.
     *
     * @throws TypographyException When the text is not UTF-8, the memory holds fewer bytes than the text, or it lies
     *                             at address 0 for a text of any bytes.
     */
    public function stops(string $text, string $language, BreakMemory $into): int;

    /**
     * Writes one byte for each byte of the UTF-8 text into memory the typesetter made, and answers the byte value
     * that says a word boundary lies after that byte.
     *
     * @throws TypographyException As stops().
     */
    public function words(string $text, string $language, BreakMemory $into): int;
}
