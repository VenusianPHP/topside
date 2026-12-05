<?php

namespace Surface\Typography\Typesetters;

use Surface\NutsAndBolts\GlyphMask;
use Surface\Typography\Drivers\PHP\PHPOutline;

/** What the php typesetter keeps of one face: each glyph's outline, or each glyph's pixels at each size. */
final class PHPKeep
{
    /** @var array<int, PHPOutline> */
    public array $outlines = [];

    /** @var array<string, GlyphMask> By the glyph and the size's bytes. */
    public array $pixels = [];

    public function __construct(public readonly bool $hasOutlines) {}

    public function pixels(int $glyph, float $size): ?GlyphMask
    {
        return $this->pixels[self::key($glyph, $size)] ?? null;
    }

    public static function key(int $glyph, float $size): string
    {
        return $glyph.':'.bin2hex(pack('e', $size));
    }
}
