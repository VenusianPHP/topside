<?php

namespace Surface\Typography\Drivers\PHP;

/**
 * Legacy 'kern' table (OpenType v0 and Apple AAT v1.0, formats 0 and 2), matching ext-letters' src/kern.c.
 */
final class PHPKern
{
    private function __construct(
        private readonly ?PHPFontBytes $table,
        private readonly bool $apple,
        private readonly int $subtableCount,
    ) {}

    public static function read(PHPSfnt $sfnt): self
    {
        $t = $sfnt->table('kern');
        if (is_null($t) || $t->length < 4) {
            return new self(null, false, 0);
        }
        $v16 = $t->u16(0);
        if ($v16 === 0) {
            $n = $t->u16(2) ?? 0;

            return new self($t, false, $n);
        }
        $v32 = $t->u32(0);
        if ($v32 === 0x00010000 && $t->length >= 8) {
            $n = $t->u32(4) ?? 0;

            return new self($t, true, $n);
        }

        return new self(null, false, 0);
    }

    public function pair(int $left, int $right): int
    {
        if (is_null($this->table) || $this->subtableCount === 0) {
            return 0;
        }
        $total = 0;
        $pos = $this->apple ? 8 : 4;

        for ($i = 0; $i < $this->subtableCount && $pos < $this->table->length; $i++) {
            if ($this->apple) {
                $len = $this->table->u32($pos);
                $cov = $this->table->u16($pos + 4);
                if (is_null($len) || is_null($cov) || $len < 8 || $pos + $len > $this->table->length) {
                    break;
                }
                $fmt = $cov & 0x00FF;
                $isHoriz = ($cov & 0x8000) === 0;
                $isCross = ($cov & 0x4000) !== 0;
                $isOverride = false;
                $isMin = false;
                $data = $this->table->sub($pos + 8, $len - 8);
                $pos += $len;
            } else {
                $len = $this->table->u16($pos + 2);
                $cov = $this->table->u16($pos + 4);
                if (is_null($len) || is_null($cov) || $len < 6 || $pos + $len > $this->table->length) {
                    break;
                }
                $fmt = ($cov >> 8) & 0xFF;
                $isHoriz = ($cov & 0x0001) !== 0;
                $isMin = ($cov & 0x0002) !== 0;
                $isCross = ($cov & 0x0004) !== 0;
                $isOverride = ($cov & 0x0008) !== 0;
                $data = $this->table->sub($pos + 6, $len - 6);
                $pos += $len;
            }

            if (! $isHoriz || $isCross || is_null($data)) {
                continue;
            }

            $val = match ($fmt) {
                0 => self::format0($data, $left, $right),
                2 => self::format2($data, $left, $right),
                default => null,
            };
            if (is_null($val)) {
                continue;
            }
            if ($isMin) {
                if ($val > $total) {
                    $total = $val;
                }
            } elseif ($isOverride) {
                $total = $val;
            } else {
                $total += $val;
            }
        }

        return $total;
    }

    private static function format0(PHPFontBytes $data, int $left, int $right): ?int
    {
        $nPairs = $data->u16(0);
        if (is_null($nPairs) || 8 + $nPairs * 6 > $data->length) {
            return null;
        }
        $key = (($left & 0xFFFF) << 16) | ($right & 0xFFFF);
        $lo = 0;
        $hi = $nPairs;
        while ($lo < $hi) {
            $mid = $lo + intdiv($hi - $lo, 2);
            $k = $data->u32(8 + $mid * 6);
            if ($key < $k) {
                $hi = $mid;
            } elseif ($key > $k) {
                $lo = $mid + 1;
            } else {
                return $data->i16(8 + $mid * 6 + 4);
            }
        }

        return null;
    }

    private static function format2(PHPFontBytes $data, int $left, int $right): ?int
    {
        $lOff = $data->u16(2);
        $rOff = $data->u16(4);
        $arrOff = $data->u16(6);
        if (is_null($lOff) || is_null($rOff) || is_null($arrOff)) {
            return null;
        }
        $lFirst = $data->u16($lOff);
        $lCount = $data->u16($lOff + 2);
        $rFirst = $data->u16($rOff);
        $rCount = $data->u16($rOff + 2);
        if (is_null($lFirst) || is_null($lCount) || is_null($rFirst) || is_null($rCount)) {
            return null;
        }
        $lClass = ($left >= $lFirst && $left < $lFirst + $lCount)
            ? ($data->u16($lOff + 4 + ($left - $lFirst) * 2) ?? 0)
            : 0;
        $rClass = ($right >= $rFirst && $right < $rFirst + $rCount)
            ? ($data->u16($rOff + 4 + ($right - $rFirst) * 2) ?? 0)
            : 0;

        return $data->i16($arrOff + $lClass + $rClass);
    }
}
