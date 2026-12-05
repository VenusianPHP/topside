<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * OpenType 'name' table family extractor matching ext-letters' src/name.c: prefers typographic family (ID 16) over
 * family (ID 1), Windows Unicode -> Unicode -> MacRoman, decoding to UTF-8.
 */
final class PHPName
{
    /** @return list<int> MacRoman 0x80..0xFF -> Unicode codepoint */
    private static function macRoman(): array
    {
        return [
            0x00C4, 0x00C5, 0x00C7, 0x00C9, 0x00D1, 0x00D6, 0x00DC, 0x00E1,
            0x00E0, 0x00E2, 0x00E4, 0x00E3, 0x00E5, 0x00E7, 0x00E9, 0x00E8,
            0x00EA, 0x00EB, 0x00ED, 0x00EC, 0x00EE, 0x00EF, 0x00F1, 0x00F3,
            0x00F2, 0x00F4, 0x00F6, 0x00F5, 0x00FA, 0x00F9, 0x00FB, 0x00FC,
            0x2020, 0x00B0, 0x00A2, 0x00A3, 0x00A7, 0x2022, 0x00B6, 0x00DF,
            0x00AE, 0x00A9, 0x2122, 0x00B4, 0x00A8, 0x2260, 0x00C6, 0x00D8,
            0x221E, 0x00B1, 0x2264, 0x2265, 0x00A5, 0x00B5, 0x2202, 0x2211,
            0x220F, 0x03C0, 0x222B, 0x00AA, 0x00BA, 0x03A9, 0x00E6, 0x00F8,
            0x00BF, 0x00A1, 0x00AC, 0x221A, 0x0192, 0x2248, 0x2206, 0x00AB,
            0x00BB, 0x2026, 0x00A0, 0x00C0, 0x00C3, 0x00D5, 0x0152, 0x0153,
            0x2013, 0x2014, 0x201C, 0x201D, 0x2018, 0x2019, 0x00F7, 0x25CA,
            0x00FF, 0x0178, 0x2044, 0x20AC, 0x2039, 0x203A, 0xFB01, 0xFB02,
            0x2021, 0x00B7, 0x201A, 0x201E, 0x2030, 0x00C2, 0x00CA, 0x00C1,
            0x00CB, 0x00C8, 0x00CD, 0x00CE, 0x00CF, 0x00CC, 0x00D3, 0x00D4,
            0xF8FF, 0x00D2, 0x00DA, 0x00DB, 0x00D9, 0x0131, 0x02C6, 0x02DC,
            0x00AF, 0x02D8, 0x02D9, 0x02DA, 0x00B8, 0x02DD, 0x02DB, 0x02C7,
        ];
    }

    public static function family(PHPSfnt $sfnt): string
    {
        $t = $sfnt->table('name');
        if (is_null($t)) {
            throw new TypographyException("The face has no 'name' table.");
        }
        $count = $t->u16(2);
        $storage = $t->u16(4);
        if (is_null($count) || is_null($storage)) {
            throw new TypographyException("The 'name' table is {$t->length} bytes, short of its 6-byte header.");
        }

        $bestRank = 0;
        $bestPlatform = 0;
        $bestSpan = null;
        for ($i = 0; $i < $count; $i++) {
            $at = 6 + $i * 12;
            $platform = $t->u16($at);
            $encoding = $t->u16($at + 2);
            $language = $t->u16($at + 4);
            $nameId = $t->u16($at + 6);
            $len = $t->u16($at + 8);
            $off = $t->u16($at + 10);
            if (is_null($off)) {
                break;
            }
            $rank = self::rank($nameId, $platform, $encoding, $language);
            if ($rank <= $bestRank || $len === 0) {
                continue;
            }
            $span = $t->sub($storage + $off, $len);
            if (is_null($span)) {
                continue;
            }
            $bestRank = $rank;
            $bestPlatform = $platform;
            $bestSpan = $span;
        }
        if ($bestRank === 0 || is_null($bestSpan)) {
            throw new TypographyException("The 'name' table holds no family name.");
        }
        $decoded = $bestPlatform === 1 ? self::decodeMacRoman($bestSpan) : self::decodeUtf16Be($bestSpan);
        if ($decoded === '') {
            throw new TypographyException("The 'name' table holds an empty family name.");
        }

        return $decoded;
    }

    private static function rank(int $nameId, int $platform, int $encoding, int $language): int
    {
        if ($nameId === 16) {
            $base = 100;
        } elseif ($nameId === 1) {
            $base = 50;
        } else {
            return 0;
        }
        if ($platform === 3 && ($encoding === 1 || $encoding === 10)) {
            return $base + ($language === 0x0409 ? 30 : 25);
        }
        if ($platform === 0) {
            return $base + 20;
        }
        if ($platform === 1 && $encoding === 0) {
            return $base + ($language === 0 ? 15 : 10);
        }

        return 0;
    }

    private static function utf8(int $cp): string
    {
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | ($cp >> 6)).chr(0x80 | ($cp & 0x3F));
        }
        if ($cp < 0x10000) {
            return chr(0xE0 | ($cp >> 12)).chr(0x80 | (($cp >> 6) & 0x3F)).chr(0x80 | ($cp & 0x3F));
        }

        return chr(0xF0 | ($cp >> 18))
            .chr(0x80 | (($cp >> 12) & 0x3F))
            .chr(0x80 | (($cp >> 6) & 0x3F))
            .chr(0x80 | ($cp & 0x3F));
    }

    private static function decodeUtf16Be(PHPFontBytes $s): string
    {
        $units = intdiv($s->length, 2);
        $out = '';
        for ($i = 0; $i < $units; $i++) {
            $u1 = $s->u16($i * 2);
            if ($u1 >= 0xD800 && $u1 <= 0xDBFF && $i + 1 < $units) {
                $u2 = $s->u16(($i + 1) * 2);
                if ($u2 >= 0xDC00 && $u2 <= 0xDFFF) {
                    $cp = 0x10000 + ((($u1 - 0xD800) << 10) | ($u2 - 0xDC00));
                    $i++;
                } else {
                    $cp = 0xFFFD;
                }
            } elseif ($u1 >= 0xDC00 && $u1 <= 0xDFFF) {
                $cp = 0xFFFD;
            } else {
                $cp = $u1;
            }
            if ($cp !== 0) {
                $out .= self::utf8($cp);
            }
        }

        return $out;
    }

    private static function decodeMacRoman(PHPFontBytes $s): string
    {
        $map = self::macRoman();
        $out = '';
        for ($i = 0; $i < $s->length; $i++) {
            $b = $s->u8($i);
            $cp = $b < 0x80 ? $b : $map[$b - 0x80];
            if ($cp !== 0) {
                $out .= self::utf8($cp);
            }
        }

        return $out;
    }
}
