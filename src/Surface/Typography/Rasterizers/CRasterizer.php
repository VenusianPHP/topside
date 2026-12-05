<?php

namespace Surface\Typography\Rasterizers;

use LetterCoverage;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\Rasterizer;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\Typography\Drivers\C\CMemory;

/**
 * The rasterizer over the letters extension: each call is the extension's, and every pixel is visited in its C. What
 * it answers lies in memory the extension owns.
 */
final class CRasterizer implements Rasterizer
{
    /** @throws TypographyException When the letters extension is not loaded. */
    public function __construct()
    {
        CMemory::extension();
    }

    public function cover(OutlineMemory $outline, float $pixelsPerEm, int $phase): ?GlyphMask
    {
        $kept = CMemory::kept($outline);
        $coverage = CMemory::ask(static fn (): ?LetterCoverage => LetterCoverage::outline($kept, $pixelsPerEm, $phase));

        return is_null($coverage) ? null : CMemory::mask($coverage);
    }

    public function enlarge(GlyphMask $pixels, float $scale): ?GlyphMask
    {
        if ($pixels->depth !== MaskDepth::ONE_BYTE) {
            throw new TypographyException('A face\'s pixels are enlarged one byte a pixel.');
        }
        $coverage = CMemory::ask(static fn (): ?LetterCoverage => LetterCoverage::enlarge(
            $pixels->address, $pixels->width, $pixels->height, $pixels->stride, $pixels->left, $pixels->top, $pixels->full, $scale,
        ));

        return is_null($coverage) ? null : CMemory::mask($coverage);
    }

    public function image(int $width, int $height, MaskDepth $depth): GlyphMask
    {
        return CMemory::mask(CMemory::ask(static fn (): LetterCoverage => LetterCoverage::image($width, $height, $depth->value)));
    }

    public function add(GlyphMask $image, GlyphMask $coverage, int $x, int $y): void
    {
        CMemory::ask(static fn () => LetterCoverage::add(
            $image->address, $image->width, $image->height, $image->stride, $image->depth->value,
            $coverage->address, $coverage->width, $coverage->height, $coverage->stride, $coverage->depth->value,
            $coverage->left, $coverage->top, $x, $y,
        ));
    }
}
