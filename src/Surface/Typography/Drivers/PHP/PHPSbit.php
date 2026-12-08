<?php

namespace Surface\Typography\Drivers\PHP;

use FFI\CData;
use Surface\Contracts\Typography\TypographyException;

/**
 * A face's bitmap strikes, 'EBLC' with 'EBDT', read by the steps of ext-letters' bundle page on bitmap strikes, for a
 * face with no outlines. A face whose glyphs are color bitmaps ('CBLC', or 'sbix' with no 'EBLC' or 'bloc') is
 * answered as $color with no sizes.
 */
final class PHPSbit
{
    /**
     * @param list<array{strike: int, xPpem: int, yPpem: int, ascender: int, descender: int}> $sizes
     */
    private function __construct(
        public readonly bool $color,
        public readonly array $sizes,
        public readonly ?PHPFontBytes $eblc,
        public readonly ?PHPFontBytes $ebdt,
        public readonly bool $hmtx,
    ) {}

    public static function read(PHPSfnt $sfnt): self
    {
        $hmtx = ($sfnt->table('hmtx')?->length ?? 0) > 0;
        if (! is_null($sfnt->table('CBLC'))) {
            return new self(true, [], null, null, $hmtx);
        }
        $eblc = $sfnt->table('EBLC') ?? $sfnt->table('bloc');
        if (is_null($eblc)) {
            return new self(! is_null($sfnt->table('sbix')), [], null, null, $hmtx);
        }
        $version = $eblc->u32(0);
        $strikes = $eblc->u32(4);
        if ($eblc->length < 8 || is_null($version) || is_null($strikes) || ! self::version($version) || $strikes >= 0x10000) {
            return new self(false, [], null, null, $hmtx);
        }
        if (8 + 48 * $strikes > $eblc->length) {
            $strikes = intdiv($eblc->length - 8, 48);
        }
        $ebdt = $sfnt->table('CBDT') ?? $sfnt->table('EBDT') ?? $sfnt->table('bdat');
        if (is_null($ebdt) || $ebdt->length === 0 || $strikes === 0) {
            return new self(false, [], null, null, $hmtx);
        }
        $sizes = [];
        for ($i = 0; $i < $strikes; $i++) {
            $size = self::line($eblc, $i);
            if ($size['xPpem'] !== 0 && $size['yPpem'] !== 0) {
                $sizes[] = $size;
            }
        }

        return new self(false, $sizes, $eblc, $ebdt, $hmtx);
    }

    /** The index of the strike whose pixels per em upright are the size, the first when two are; null when none is. */
    public function strike(float $size): ?int
    {
        foreach ($this->sizes as $i => $strike) {
            if ((float) $strike['yPpem'] === $size) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Glyph $glyph's pixels at size $size (an index of $sizes): its width, height, left, top (y down), the value of
     * full coverage, and its pixels a byte each with the font's values; null for a glyph with none.
     *
     * @return array{width: int, height: int, left: int, top: int, full: int, pixels: CData}|null
     *
     * @throws TypographyException When the glyph's image does not hold what is read from it, or is in color.
     */
    public function glyph(int $size, int $glyph): ?array
    {
        return (new PHPSbitImage($this, $this->sizes[$size]['strike'], $glyph))->load();
    }

    /** The table version ext-letters takes, as FreeType does: 2.0 or 3.0, either half, in either byte order. */
    private static function version(int $version): bool
    {
        return ($version & 0xFFFF0000) === 0x00020000 || ($version & 0x0000FFFF) === 0x00000200
            || ($version & 0xFFFF0000) === 0x00030000 || ($version & 0x0000FFFF) === 0x00000300;
    }

    /**
     * A strike's line, in pixels, as the bundle's steps set it from its horizontal line metrics.
     *
     * @return array{strike: int, xPpem: int, yPpem: int, ascender: int, descender: int}
     */
    private static function line(PHPFontBytes $eblc, int $strike): array
    {
        $at = 8 + 48 * $strike;
        $ascender = $eblc->i8($at + 16);
        $descender = $eblc->i8($at + 17);
        $before = $eblc->i8($at + 24);
        $after = $eblc->i8($at + 25);
        $yPpem = $eblc->u8($at + 45);
        if ($descender > 0) {
            if ($after < 0) {
                $descender = -$descender;
            }
        } elseif ($descender === 0 && $ascender === 0) {
            if ($before !== 0 || $after !== 0) {
                $ascender = $before;
                $descender = $after;
            } else {
                $ascender = $yPpem;
                $descender = 0;
            }
        }
        if ($ascender - $descender === 0) {
            $descender = $ascender - $yPpem;
        }

        return ['strike' => $strike, 'xPpem' => $eblc->u8($at + 44), 'yPpem' => $yPpem, 'ascender' => $ascender, 'descender' => $descender];
    }
}
