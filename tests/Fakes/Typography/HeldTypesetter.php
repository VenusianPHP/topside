<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\Typesetter;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\NutsAndBolts\PathMemory;
use Venusian\Topside\Tests\Fakes\HeldMemory;

/** A typesetter whose break memory a test holds, for a fake line breaker to write into; all else is the typesetter's it is given. */
final class HeldTypesetter implements Typesetter
{
    public function __construct(private readonly Typesetter $typesetter) {}

    public function missing(ShapedRun $run): array
    {
        return $this->typesetter->missing($run);
    }

    public function cluster(ShapedRun $run, int $at): array
    {
        return $this->typesetter->cluster($run, $at);
    }

    public function advance(ShapedRun $run, int $from, int $to): float
    {
        return $this->typesetter->advance($run, $from, $to);
    }

    public function breakMemory(int $length): BreakMemory
    {
        $made = $this->typesetter->breakMemory($length);
        if ($made->length === 0) {
            return $made;
        }
        $bytes = new HeldMemory(str_repeat("\0", $length));

        return new BreakMemory($bytes->address, $length, $bytes);
    }

    public function fit(string $text, array $runs, BreakMemory $breaks, BreakValues $values, float $width): array
    {
        return $this->typesetter->fit($text, $runs, $breaks, $values, $width);
    }

    public function reach(ShapedRun $run, int $from, int $at, BreakMemory $stops, int $stop): float
    {
        return $this->typesetter->reach($run, $from, $at, $stops, $stop);
    }

    public function stop(ShapedRun $run, int $from, int $to, float $distance, BreakMemory $stops, int $stop): array
    {
        return $this->typesetter->stop($run, $from, $to, $distance, $stops, $stop);
    }

    public function around(BreakMemory $stops, int $stop, int $at): array
    {
        return $this->typesetter->around($stops, $stop, $at);
    }

    public function place(ShapedRun $run, int $from, int $to, FontFace $face, float $size, float $x, float $y): GlyphRun
    {
        return $this->typesetter->place($run, $from, $to, $face, $size, $x, $y);
    }

    public function lacking(GlyphRun $run, ?float $maskSize): array
    {
        return $this->typesetter->lacking($run, $maskSize);
    }

    public function keepOutline(FontFace $face, int $glyph, OutlineMemory $outline): void
    {
        $this->typesetter->keepOutline($face, $glyph, $outline);
    }

    public function keepMask(FontFace $face, int $glyph, float $size, GlyphMask $mask): void
    {
        $this->typesetter->keepMask($face, $glyph, $size, $mask);
    }

    public function outline(GlyphRun $run, FillRule $rule): ?PathMemory
    {
        return $this->typesetter->outline($run, $rule);
    }

    public function mask(GlyphRun $run, float $scale, MaskDepth $depth): GlyphMask
    {
        return $this->typesetter->mask($run, $scale, $depth);
    }

    public function ink(GlyphRun $run): ?array
    {
        return $this->typesetter->ink($run);
    }
}
