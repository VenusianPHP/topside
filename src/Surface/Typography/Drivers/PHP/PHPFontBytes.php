<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;
use Surface\Contracts\Typography\TypographyException;

/**
 * A bounded slice of an OpenType font file's bytes, which lie in FFI memory and are read there, big-endian, each read
 * checked against the slice; and the integer fixed-point arithmetic the php drivers' OpenType readers share.
 */
final readonly class PHPFontBytes
{
    /** @param CData $bytes the whole file's, uint8_t[] */
    public function __construct(
        public CData $bytes,
        public int $offset,
        public int $length,
    ) {}

    /**
     * The bytes of the file at a path, read by the C library straight into FFI memory; null, with no warning raised, when
     * it cannot be opened. PHP opens it first, so what PHP may not open is not read, and copies what is no plain file, such
     * as one in an archive, to one that is.
     */
    public static function read(string $path): ?self
    {
        set_error_handler(static fn (): bool => true);
        try {
            $stream = fopen($path, 'rb');
            if ($stream === false) {
                return null;
            }
            if (stream_get_meta_data($stream)['wrapper_type'] !== 'plainfile' || (fstat($stream)['mode'] & 0170000) !== 0100000) {
                $plain = tmpfile();
                if ($plain === false) {
                    return null;
                }
                stream_copy_to_stream($stream, $plain);
                fflush($plain);
                $stream = $plain;
            }

            return self::load(realpath(stream_get_meta_data($stream)['uri']), fstat($stream)['size']);
        } finally {
            restore_error_handler();
        }
    }

    /** $size bytes of a plain file, or as many as it has; null when it cannot be opened. */
    private static function load(string $path, int $size): ?self
    {
        $ffi = PHPMemory::files();
        $file = $ffi->fopen($path, 'rb');
        if (is_null($file)) {
            return null;
        }
        $bytes = PHPMemory::owned('uint8_t', $size);
        $length = $size === 0 ? 0 : $ffi->fread($bytes, 1, $size, $file);
        $ffi->fclose($file);

        return new self($bytes, 0, $length);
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

    /** Copies $length bytes, natively, into memory of at least as many; the caller has checked that they fit. */
    public function copy(int $at, int $length, CData $to): void
    {
        FFI::memcpy($to, $this->bytes + ($this->offset + $at), $length);
    }

    public function u8(int $at): ?int
    {
        if (! $this->fits($at, 1)) {
            return null;
        }

        return $this->bytes[$this->offset + $at];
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

        return ($this->bytes[$p] << 8) | $this->bytes[$p + 1];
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

        return ($this->bytes[$p] << 16) | ($this->bytes[$p + 1] << 8) | $this->bytes[$p + 2];
    }

    public function u32(int $at): ?int
    {
        if (! $this->fits($at, 4)) {
            return null;
        }
        $p = $this->offset + $at;

        return ($this->bytes[$p] << 24)
            | ($this->bytes[$p + 1] << 16)
            | ($this->bytes[$p + 2] << 8)
            | $this->bytes[$p + 3];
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
            $v = ($v << 8) | $this->bytes[$p + $i];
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

    /** @throws TypographyException When the path is no file that can be read. */
    public static function readFile(string $path): self
    {
        $file = is_file($path) && is_readable($path) ? self::read($path) : null;

        return $file ?? throw new TypographyException("The file {$path} could not be opened.");
    }
}
