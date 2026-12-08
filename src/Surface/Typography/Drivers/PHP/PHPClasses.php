<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;

/**
 * Each code point's class as one byte of FFI memory, a table for each of PHPUnicodeTables' packed ones: a rule reads the
 * byte at the code point. A table is made once, by a native fill for each of its ranges.
 */
final class PHPClasses
{
    private const int CODE_POINTS = 0x110000;

    private static ?CData $lines = null;

    private static ?CData $graphemes = null;

    private static ?CData $words = null;

    /** uint8_t[0x110000]: numbers of PHPUnicodeTables::LINE_CLASSES. */
    public static function lines(): CData
    {
        return self::$lines ??= self::table(PHPUnicodeTables::lines(), PHPUnicodeTables::LINE_LV, PHPUnicodeTables::LINE_LVT);
    }

    /** uint8_t[0x110000]: PHPUnicodeTables' GRAPHEME_ classes. */
    public static function graphemes(): CData
    {
        return self::$graphemes ??= self::table(PHPUnicodeTables::graphemes(), PHPUnicodeTables::GRAPHEME_LV, PHPUnicodeTables::GRAPHEME_LVT);
    }

    /** uint8_t[0x110000]: PHPUnicodeTables' WORD_ classes. */
    public static function words(): CData
    {
        return self::$words ??= self::table(PHPUnicodeTables::words());
    }

    /**
     * @param int|null $open the class of a Hangul syllable with no final consonant
     * @param int|null $closed the class of one with a final consonant
     */
    private static function table(string $packed, ?int $open = null, ?int $closed = null): CData
    {
        $records = base64_decode($packed);
        $count = intdiv(strlen($records), 8);
        $ranges = PHPMemory::bytes($records);
        $numbers = PHPMemory::at(PHPMemory::first($ranges, 'uint8_t'), 'uint32_t');
        $table = PHPMemory::owned('uint8_t', self::CODE_POINTS);
        $address = PHPMemory::first($table, 'uint8_t');
        for ($i = 0; $i < $count; $i++) {
            $first = $numbers[2 * $i];
            $last = $numbers[2 * $i + 1];
            FFI::memset(PHPMemory::at($address + $first, 'uint8_t'), $last & 0xFF, ($last >> 8) - $first + 1);
        }
        if (! is_null($open) && ! is_null($closed)) {
            FFI::memset(PHPMemory::at($address + 0xAC00, 'uint8_t'), $closed, 11172);
            for ($cp = 0xAC00; $cp <= 0xD7A3; $cp += 28) {
                $table[$cp] = $open;
            }
        }

        return $table;
    }
}
