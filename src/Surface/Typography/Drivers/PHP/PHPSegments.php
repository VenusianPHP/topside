<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;
use Surface\Typography\Drivers\PHP\PHPUnicodeTables as U;

/**
 * Text segmentation: the extended grapheme cluster and word boundaries of UAX #29 at the Unicode version of
 * PHPUnicodeTables, with no tailoring. One pass over the text, a code point at a time, its class read from FFI memory and
 * each boundary written where it goes; what came before is a few numbers, and nothing is kept for each code point.
 */
final class PHPSegments
{
    /** What is written after a byte: no boundary, or one. */
    public const int NONE = 0;

    public const int END = 1;

    /* Sets of grapheme classes, a bit for each. */
    private const int CONTROLS = 1 << U::GRAPHEME_CR | 1 << U::GRAPHEME_LF | 1 << U::GRAPHEME_CONTROL;

    private const int EXTENDS = 1 << U::GRAPHEME_EXTEND | 1 << U::GRAPHEME_EXTEND_INCB_EXTEND | 1 << U::GRAPHEME_EXTEND_INCB_LINKER;

    private const int CONJOINS = 1 << U::GRAPHEME_EXTEND_INCB_EXTEND | 1 << U::GRAPHEME_ZWJ_INCB_EXTEND;

    private const int FOLLOWS = self::EXTENDS | 1 << U::GRAPHEME_ZWJ_INCB_EXTEND | 1 << U::GRAPHEME_SPACINGMARK;

    private const int AFTER_V = 1 << U::GRAPHEME_V | 1 << U::GRAPHEME_T;

    /** What goes on a Hangul syllable after each of its parts: GB6, GB7, GB8. */
    private const array SYLLABLE = [
        U::GRAPHEME_L => 1 << U::GRAPHEME_L | 1 << U::GRAPHEME_V | 1 << U::GRAPHEME_LV | 1 << U::GRAPHEME_LVT,
        U::GRAPHEME_V => self::AFTER_V,
        U::GRAPHEME_LV => self::AFTER_V,
        U::GRAPHEME_T => 1 << U::GRAPHEME_T,
        U::GRAPHEME_LVT => 1 << U::GRAPHEME_T,
    ];

    /* Sets of word classes, a bit for each. */
    private const int NEWLINES = 1 << U::WORD_CR | 1 << U::WORD_LF | 1 << U::WORD_NEWLINE;

    private const int IGNORED = 1 << U::WORD_EXTEND | 1 << U::WORD_FORMAT | 1 << U::WORD_ZWJ;

    private const int PICTOGRAPHS = 1 << U::WORD_EXTENDED_PICTOGRAPHIC | 1 << U::WORD_ALETTER_EXTENDED_PICTOGRAPHIC;

    private const int HEBREW = 1 << U::WORD_HEBREW_LETTER;

    private const int LETTERS = 1 << U::WORD_ALETTER | 1 << U::WORD_ALETTER_EXTENDED_PICTOGRAPHIC | self::HEBREW;

    private const int DIGITS = 1 << U::WORD_NUMERIC;

    private const int IN_BOTH = 1 << U::WORD_MIDNUMLET | 1 << U::WORD_SINGLE_QUOTE;

    private const int IN_LETTERS = self::IN_BOTH | 1 << U::WORD_MIDLETTER;

    private const int IN_DIGITS = self::IN_BOTH | 1 << U::WORD_MIDNUM;

    private const int JOINED = self::LETTERS | self::DIGITS | 1 << U::WORD_KATAKANA;

    private const int JOINER = 1 << U::WORD_EXTENDNUMLET;

    /** Writes END at the last byte of each grapheme cluster of UTF-8 text, and NONE at every other byte. */
    public static function graphemes(string $text, CData $out): void
    {
        $length = strlen($text);
        if ($length === 0) {
            return;
        }
        FFI::memset($out, self::NONE, $length);
        $classes = PHPClasses::graphemes();
        $before = U::GRAPHEME_OTHER;
        $regional = false;   // an odd number of Regional_Indicator end here
        $pictograph = 0;     // 1 for Extended_Pictographic Extend*, 2 with a ZWJ after them
        $conjunct = 0;       // 1 for a consonant and what extends it, 2 with a linker among that
        for ($at = 0; $at < $length;) {
            $first = $at;
            $class = $classes[self::take($text, $at)];
            $bit = 1 << $class;
            if ($first > 0) {
                $joined = match (true) {
                    $before === U::GRAPHEME_CR && $class === U::GRAPHEME_LF => true,          // GB3
                    ((1 << $before | $bit) & self::CONTROLS) !== 0 => false,                  // GB4, GB5
                    ($bit & self::FOLLOWS) !== 0, $before === U::GRAPHEME_PREPEND => true,    // GB9, GB9a, GB9b
                    $class === U::GRAPHEME_INCB_CONSONANT => $conjunct === 2,                 // GB9c
                    $class === U::GRAPHEME_EXTENDED_PICTOGRAPHIC => $pictograph === 2,        // GB11
                    $class === U::GRAPHEME_REGIONAL_INDICATOR => $regional,                   // GB12, GB13
                    default => ((self::SYLLABLE[$before] ?? 0) & $bit) !== 0,                 // GB6, GB7, GB8, GB999
                };
                if (! $joined) {
                    $out[$first - 1] = self::END;
                }
            }
            $regional = $class === U::GRAPHEME_REGIONAL_INDICATOR && ! $regional;
            $pictograph = match (true) {
                $class === U::GRAPHEME_EXTENDED_PICTOGRAPHIC => 1,
                $pictograph === 1 && $class === U::GRAPHEME_ZWJ_INCB_EXTEND => 2,
                $pictograph === 1 && ($bit & self::EXTENDS) !== 0 => 1,
                default => 0,
            };
            $conjunct = match (true) {
                $class === U::GRAPHEME_INCB_CONSONANT => 1,
                $conjunct > 0 && $class === U::GRAPHEME_EXTEND_INCB_LINKER => 2,
                ($bit & self::CONJOINS) !== 0 => $conjunct,
                default => 0,
            };
            $before = $class;
        }
        // GB2.
        $out[$length - 1] = self::END;
    }

    /** Writes END at the last byte before each word boundary of UTF-8 text, and NONE at every other byte. */
    public static function words(string $text, CData $out): void
    {
        $length = strlen($text);
        if ($length === 0) {
            return;
        }
        FFI::memset($out, self::NONE, $length);
        $classes = PHPClasses::words();
        $before = U::WORD_OTHER;   // the class just before
        $last = 0;                 // the bit of the last class rule WB4 does not ignore
        $second = 0;               // the bit of the one before that
        $regional = false;         // an odd number of Regional_Indicator end here
        $held = -1;                // a byte whose boundary the next class not ignored decides: none when it is in $unless
        $unless = 0;
        for ($at = 0; $at < $length;) {
            $first = $at;
            $class = $classes[self::take($text, $at)];
            $bit = 1 << $class;
            $free = $first === 0 || ((1 << $before) & self::NEWLINES) !== 0;
            if (! $free && ($bit & self::IGNORED) !== 0) {
                // WB4.
                $before = $class;

                continue;
            }
            if ($held >= 0) {
                if (($bit & $unless) === 0) {
                    $out[$held] = self::END;
                }
                $held = -1;
            }
            $unless = 0;
            $joined = match (true) {
                $first === 0, $before === U::WORD_CR && $class === U::WORD_LF => true,                            // WB3
                $free, ($bit & self::NEWLINES) !== 0 => false,                                                    // WB3a, WB3b
                $before === U::WORD_ZWJ && ($bit & self::PICTOGRAPHS) !== 0 => true,                              // WB3c
                $before === U::WORD_WSEGSPACE && $class === U::WORD_WSEGSPACE => true,                            // WB3d
                ($last & (self::LETTERS | self::DIGITS)) !== 0 && ($bit & (self::LETTERS | self::DIGITS)) !== 0,  // WB5, WB8, WB9, WB10
                ($second & self::LETTERS) !== 0 && ($last & self::IN_LETTERS) !== 0 && ($bit & self::LETTERS) !== 0,  // WB7
                $last === self::HEBREW && $class === U::WORD_SINGLE_QUOTE,                                        // WB7a
                $second === self::HEBREW && $last === 1 << U::WORD_DOUBLE_QUOTE && $bit === self::HEBREW,         // WB7c
                $second === self::DIGITS && ($last & self::IN_DIGITS) !== 0 && $bit === self::DIGITS,             // WB11
                $last === 1 << U::WORD_KATAKANA && $class === U::WORD_KATAKANA,                                   // WB13
                ($last & (self::JOINED | self::JOINER)) !== 0 && $bit === self::JOINER,                           // WB13a
                $last === self::JOINER && ($bit & self::JOINED) !== 0 => true,                                    // WB13b
                $class === U::WORD_REGIONAL_INDICATOR => $regional,                                               // WB15, WB16
                default => false,                                                                                 // WB999
            };
            if (! $joined) {
                $unless = match (true) {
                    $free => 0,
                    ($last & self::LETTERS) !== 0 && ($bit & self::IN_LETTERS) !== 0 => self::LETTERS,            // WB6
                    $last === self::HEBREW && $class === U::WORD_DOUBLE_QUOTE => self::HEBREW,                    // WB7b
                    $last === self::DIGITS && ($bit & self::IN_DIGITS) !== 0 => self::DIGITS,                     // WB12
                    default => 0,
                };
                if ($unless !== 0) {
                    $held = $first - 1;
                } else {
                    $out[$first - 1] = self::END;
                }
            }
            $regional = $class === U::WORD_REGIONAL_INDICATOR && ! $regional;
            $second = $last;
            $last = $bit;
            $before = $class;
        }
        if ($held >= 0) {
            $out[$held] = self::END;
        }
        // WB2.
        $out[$length - 1] = self::END;
    }

    /** The code point of UTF-8 text at $at, which moves past it. */
    public static function take(string $text, int &$at): int
    {
        $lead = ord($text[$at++]);
        if ($lead < 0x80) {
            return $lead;
        }
        if ($lead < 0xE0) {
            return ($lead & 0x1F) << 6 | ord($text[$at++]) & 0x3F;
        }
        if ($lead < 0xF0) {
            return ($lead & 0x0F) << 12 | (ord($text[$at++]) & 0x3F) << 6 | ord($text[$at++]) & 0x3F;
        }

        return ($lead & 0x07) << 18 | (ord($text[$at++]) & 0x3F) << 12 | (ord($text[$at++]) & 0x3F) << 6 | ord($text[$at++]) & 0x3F;
    }
}
