<?php

namespace Surface\Typography\Drivers\PHP;

/**
 * The 'kern' table, OpenType version 0 and Apple version 1.0, formats 0 and 2, read as the c shaper reads it.
 */
final class PHPKern
{
    private function __construct(
        private readonly ?PHPFontBytes $table,
    ) {}

    public static function read(PHPSfnt $sfnt): self
    {
        return new self($sfnt->table('kern'));
    }

    /** Whether the face has a 'kern' table. */
    public function present(): bool
    {
        return ! is_null($this->table);
    }

    /** The kerning of a pair of glyphs, in font units. */
    public function pair(int $left, int $right): int
    {
        $t = $this->table;
        if (is_null($t) || $left > 0xFFFF || $right > 0xFFFF) {
            return 0;
        }
        $version = $t->u16(0);
        if (is_null($version)) {
            return 0;
        }
        $total = 0;
        if ($version === 0) {
            // The last subtable runs to the end of the table whatever its 16-bit length says: a subtable longer than
            // 65535 bytes has a length that wrapped.
            $count = $t->u16(2);
            if (is_null($count)) {
                return 0;
            }
            $at = 4;
            for ($i = 0; $i < $count && $at + 6 <= $t->length; $i++) {
                $length = $t->u16($at + 2);
                $coverage = $t->u16($at + 4);
                if ($i + 1 === $count) {
                    return self::subtable0($t->from($at), $coverage, $left, $right, $total);
                }
                if ($length < 6 || $at + $length > $t->length) {
                    break;
                }
                $total = self::subtable0($t->sub($at, $length), $coverage, $left, $right, $total);
                $at += $length;
            }

            return $total;
        }
        $count = $t->u32(4);
        if ($t->u32(0) !== 0x00010000 || is_null($count)) {
            return 0;
        }
        $at = 8;
        for ($i = 0; $i < $count && $at + 8 <= $t->length; $i++) {
            $length = $t->u32($at);
            $coverage = $t->u16($at + 4);
            if ($length < 8 || $at + $length > $t->length) {
                break;
            }
            // Horizontal only, and neither cross-stream nor a variation.
            if (($coverage & 0xE000) === 0) {
                $sub = $t->sub($at, $length);
                $format = $coverage & 0x00FF;
                if ($format === 0) {
                    $total += self::format0($sub->from(8), $left, $right);
                } elseif ($format === 2) {
                    $total += self::format2($sub, 8, $left, $right);
                }
            }
            $at += $length;
        }

        return $total;
    }

    /**
     * One OpenType version 0 subtable's kerning for the pair added to $total, or put in its place for an override
     * one: horizontal subtables only, and neither a minimum nor a cross-stream one.
     */
    private static function subtable0(PHPFontBytes $sub, int $coverage, int $left, int $right, int $total): int
    {
        if (($coverage & 0x0001) === 0 || ($coverage & 0x0002) !== 0 || ($coverage & 0x0004) !== 0 || $sub->length < 6) {
            return $total;
        }
        $v = match ($coverage >> 8) {
            0 => self::format0($sub->from(6), $left, $right),
            2 => self::format2($sub, 6, $left, $right),
            default => 0,
        };

        return ($coverage & 0x0008) !== 0 ? $v : $total + $v;
    }

    private static function format0(PHPFontBytes $body, int $left, int $right): int
    {
        $count = $body->u16(0);
        if (is_null($count) || 8 + $count * 6 > $body->length) {
            return 0;
        }
        $key = ($left << 16) | ($right & 0xFFFF);
        $lo = 0;
        $hi = $count;
        while ($lo < $hi) {
            $mid = $lo + intdiv($hi - $lo, 2);
            $pair = $body->u32(8 + $mid * 6);
            if ($key < $pair) {
                $hi = $mid;
            } elseif ($key > $pair) {
                $lo = $mid + 1;
            } else {
                return $body->i16(8 + $mid * 6 + 4);
            }
        }

        return 0;
    }

    /**
     * Format 2: the class tables and the array are at offsets from the subtable's start, read after its header of
     * $header bytes; a left class is the offset of its row, a right class that of its column in the row.
     */
    private static function format2(PHPFontBytes $sub, int $header, int $left, int $right): int
    {
        $leftOff = $sub->u16($header + 2);
        $rightOff = $sub->u16($header + 4);
        $arrayOff = $sub->u16($header + 6);
        if (is_null($leftOff) || is_null($rightOff) || is_null($arrayOff)) {
            return 0;
        }
        $leftFirst = $sub->u16($leftOff);
        $leftCount = $sub->u16($leftOff + 2);
        $row = ! is_null($leftFirst) && ! is_null($leftCount) && $left >= $leftFirst && $left < $leftFirst + $leftCount
            ? ($sub->u16($leftOff + 4 + ($left - $leftFirst) * 2) ?? 0)
            : $arrayOff;
        $rightFirst = $sub->u16($rightOff);
        $rightCount = $sub->u16($rightOff + 2);
        $column = ! is_null($rightFirst) && ! is_null($rightCount) && $right >= $rightFirst && $right < $rightFirst + $rightCount
            ? ($sub->u16($rightOff + 4 + ($right - $rightFirst) * 2) ?? 0)
            : 0;

        return $sub->i16($row + $column) ?? 0;
    }
}
