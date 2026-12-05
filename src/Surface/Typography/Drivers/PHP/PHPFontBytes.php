<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * A bounded slice of an OpenType font file's bytes, read big-endian with bounds checks on every read, plus the exact
 * integer fixed-point arithmetic shared by topside's pure-PHP OpenType readers (matching ext-letters bit for bit).
 */
final readonly class PHPFontBytes
{
    public function __construct(
        public string $bytes,
        public int $offset,
        public int $length,
    ) {}

    public static function of(string $bytes): self
    {
        return new self($bytes, 0, strlen($bytes));
    }

    public function fits(int $at, int $length): bool
    {
        return $at >= 0 && $length >= 0 && $at <= $this->length && $length <= $this->length - $at;
    }

    public function sub(int $at, int $length): ?self
    {
        if (! $this->fits($at, $length)) {
            return null;
        }

        return new self($this->bytes, $this->offset + $at, $length);
    }

    public function from(int $at): ?self
    {
        if ($at < 0 || $at > $this->length) {
            return null;
        }

        return new self($this->bytes, $this->offset + $at, $this->length - $at);
    }

    public function raw(int $at, int $length): ?string
    {
        if (! $this->fits($at, $length)) {
            return null;
        }

        return substr($this->bytes, $this->offset + $at, $length);
    }

    public function u8(int $at): ?int
    {
        if (! $this->fits($at, 1)) {
            return null;
        }

        return ord($this->bytes[$this->offset + $at]);
    }

    public function i8(int $at): ?int
    {
        $v = $this->u8($at);

        return is_null($v) ? null : self::toInt8($v);
    }

    public function u16(int $at): ?int
    {
        if (! $this->fits($at, 2)) {
            return null;
        }
        $p = $this->offset + $at;

        return (ord($this->bytes[$p]) << 8) | ord($this->bytes[$p + 1]);
    }

    public function i16(int $at): ?int
    {
        $v = $this->u16($at);

        return is_null($v) ? null : self::toInt16($v);
    }

    public function u24(int $at): ?int
    {
        if (! $this->fits($at, 3)) {
            return null;
        }
        $p = $this->offset + $at;

        return (ord($this->bytes[$p]) << 16) | (ord($this->bytes[$p + 1]) << 8) | ord($this->bytes[$p + 2]);
    }

    public function u32(int $at): ?int
    {
        if (! $this->fits($at, 4)) {
            return null;
        }
        $p = $this->offset + $at;

        return (ord($this->bytes[$p]) << 24)
            | (ord($this->bytes[$p + 1]) << 16)
            | (ord($this->bytes[$p + 2]) << 8)
            | ord($this->bytes[$p + 3]);
    }

    public function i32(int $at): ?int
    {
        $v = $this->u32($at);

        return is_null($v) ? null : self::toInt32($v);
    }

    public function uint(int $at, int $size): ?int
    {
        if ($size < 1 || $size > 4 || ! $this->fits($at, $size)) {
            return null;
        }
        $p = $this->offset + $at;
        $v = 0;
        for ($i = 0; $i < $size; $i++) {
            $v = ($v << 8) | ord($this->bytes[$p + $i]);
        }

        return $v;
    }

    public static function tag(string $text): int
    {
        return (ord($text[0]) << 24) | (ord($text[1]) << 16) | (ord($text[2]) << 8) | ord($text[3]);
    }

    public static function tagText(int $tag): string
    {
        $out = '';
        for ($i = 0; $i < 4; $i++) {
            $c = ($tag >> (24 - 8 * $i)) & 0xFF;
            $out .= ($c >= 0x20 && $c <= 0x7E) ? chr($c) : '?';
        }

        return $out;
    }

    public static function toInt8(int $v): int
    {
        $v &= 0xFF;

        return $v >= 0x80 ? $v - 0x100 : $v;
    }

    public static function toInt16(int $v): int
    {
        $v &= 0xFFFF;

        return $v >= 0x8000 ? $v - 0x10000 : $v;
    }

    public static function toInt32(int $v): int
    {
        $v &= 0xFFFFFFFF;

        return $v >= 0x80000000 ? $v - 0x100000000 : $v;
    }

    public static function addInt32(int $a, int $b): int
    {
        return self::toInt32($a + $b);
    }

    public static function subInt32(int $a, int $b): int
    {
        return self::toInt32($a - $b);
    }

    /** (|a| * |b| + |c| / 2) / |c| with the sign of a * b / c; 0x7FFFFFFF when c is 0. */
    public static function mulDiv(int $a, int $b, int $c): int
    {
        $sign = 1;
        if ($a < 0) {
            $sign = -$sign;
            $a = -$a;
        }
        if ($b < 0) {
            $sign = -$sign;
            $b = -$b;
        }
        if ($c < 0) {
            $sign = -$sign;
            $c = -$c;
        }
        if ($c === 0) {
            return $sign < 0 ? -0x7FFFFFFF : 0x7FFFFFFF;
        }
        $d = intdiv($a * $b + ($c >> 1), $c);

        return $sign < 0 ? -$d : $d;
    }

    /** a * b / 65536, rounded to nearest, half away from zero: (a * b + 0x8000 - (a * b < 0)) >> 16. */
    public static function mulFix(int $a, int $b): int
    {
        $ab = $a * $b;

        return ($ab + 0x8000 - ($ab < 0 ? 1 : 0)) >> 16;
    }

    /** a * 65536 / b, matching lt_divfix. */
    public static function divFix(int $a, int $b): int
    {
        return self::mulDiv($a, 65536, $b);
    }

    /** 16.16 to 26.6: (x + 512) >> 10. */
    public static function fixedTo26_6(int $x): int
    {
        return ($x + 0x200) >> 10;
    }

    /** 16.16 to whole integer: (x + 32768) >> 16. */
    public static function fixedToInt(int $x): int
    {
        return ($x + 0x8000) >> 16;
    }

    /** Reads a file from disk into a PHPFontBytes slice. */
    public static function readFile(string $path): self
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new TypographyException("Cannot open {$path}: the file cannot be read.");
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new TypographyException("Cannot open {$path}: the file cannot be read.");
        }

        return self::of($raw);
    }
}
