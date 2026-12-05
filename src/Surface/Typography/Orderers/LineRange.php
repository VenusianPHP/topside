<?php

namespace Surface\Typography\Orderers;

use Surface\Contracts\Typography\TypographyException;

/** What every text orderer refuses of a text and of a line, in the same words. */
final class LineRange
{
    /** @throws TypographyException When the text is not UTF-8. */
    public static function text(string $text): void
    {
        if (preg_match('//u', $text) !== 1) {
            throw new TypographyException('A text to order is UTF-8.');
        }
    }

    /** @throws TypographyException When the bytes are not a range of the paragraph, or either end is inside a character. */
    public static function check(string $text, int $from, int $to): void
    {
        $length = strlen($text);
        if ($from < 0 || $to < $from || $to > $length) {
            throw new TypographyException("A line is a range of the paragraph's bytes 0 to {$length}, got {$from} to {$to}.");
        }
        foreach ([$from, $to] as $at) {
            if ($at < $length && (ord($text[$at]) & 0xC0) === 0x80) {
                throw new TypographyException("A line starts and ends at a character; byte {$at} is inside one.");
            }
        }
    }
}
