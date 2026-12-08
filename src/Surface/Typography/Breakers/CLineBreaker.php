<?php

namespace Surface\Typography\Breakers;

use LetterLineBreaker;
use Surface\Contracts\Typography\CaretBreaker;
use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Surface\Typography\Drivers\C\CMemory;

/**
 * 'c': where a line may end, by the rules of UAX #14, and where a caret may stand and a word ends, by those of UAX #29,
 * with no tailoring, over ext-letters' LetterLineBreaker, which writes the whole text's into the typesetter's memory in
 * one call. With no tailoring the language changes nothing.
 */
class CLineBreaker implements CaretBreaker, LineBreaker
{
    /**
     * @throws TypographyException When the text is not UTF-8, the memory holds fewer bytes than the text, or it lies at
     *                             address 0 for a text of any bytes.
     */
    public function breaks(string $text, string $language, BreakMemory $into): BreakValues
    {
        self::takes($text, $into);
        CMemory::ask(static fn () => LetterLineBreaker::breaks($text, $into->address, $into->length));

        return new BreakValues(LETTER_BREAK_MAY, LETTER_BREAK_MUST);
    }

    public function stops(string $text, string $language, BreakMemory $into): int
    {
        self::takes($text, $into);
        CMemory::ask(static fn () => LetterLineBreaker::stops($text, $into->address, $into->length));

        return LETTER_CARET_STOP;
    }

    public function words(string $text, string $language, BreakMemory $into): int
    {
        self::takes($text, $into);
        CMemory::ask(static fn () => LetterLineBreaker::words($text, $into->address, $into->length));

        return LETTER_WORD_END;
    }

    /** @throws TypographyException When the text is not one to read, or the memory not one to write it into. */
    private static function takes(string $text, BreakMemory $into): void
    {
        $length = strlen($text);
        if (preg_match('//u', $text) !== 1) {
            throw new TypographyException('A text to break is UTF-8.');
        }
        if ($into->length < $length) {
            throw new TypographyException("Break memory holds {$into->length} bytes, need {$length}.");
        }
        if ($length > 0 && $into->address === 0) {
            throw new TypographyException('Break memory at address 0 holds no bytes.');
        }
    }
}
