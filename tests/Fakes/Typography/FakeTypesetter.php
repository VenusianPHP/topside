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
use Surface\NutsAndBolts\GlyphMemory;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\NutsAndBolts\PathMemory;
use Surface\NutsAndBolts\TypesetRun;
use Venusian\Topside\Tests\Fakes\HeldMemory;
use Venusian\Topside\Tests\Fakes\Graphics\Asked;

/**
 * A typesetter that reads and writes no memory: it places runs of no glyphs, answers how far a run advances, which
 * glyphs it lacks, a byte for a cluster and for a character, one line for a paragraph, and a run's ink box, outline and mask with what it
 * is given, and writes down what it is asked to place and to keep. It counts what it is asked.
 */
class FakeTypesetter implements Typesetter
{
    use Asked;

    /** @var list<array{int, int, string, float, float, float}> Each place(): its range, its face's key, its size and its origin. */
    public array $placed = [];

    /** @var list<array{int, ?float}> Each glyph kept: its number, and the size of its pixels; null for an outline. */
    public array $kept = [];

    /**
     * @param array{float, float, float, float}|null $ink
     * @param list<int> $lacking
     */
    public function __construct(
        public ?array $ink = null,
        public ?PathMemory $outline = null,
        public ?GlyphMask $mask = null,
        public float $advance = 0.0,
        public array $lacking = [],
    ) {}

    /** A run of $face at $size placed by this typesetter. */
    public function run(FontFace $face = new BlankFace(), float $size = 16.0): TypesetRun
    {
        return new TypesetRun($face, $size, new GlyphMemory(0, 0, 0, $this), $this);
    }

    public function missing(ShapedRun $run): array
    {
        $this->counted('missing');

        return [];
    }

    public function cluster(ShapedRun $run, int $at): array
    {
        $this->counted('cluster');

        return [$at, $at + 1];
    }

    public function advance(ShapedRun $run, int $from, int $to): float
    {
        $this->counted('advance');

        return $this->advance;
    }

    public function breakMemory(int $length): BreakMemory
    {
        $this->counted('breakMemory');
        if ($length <= 0) {
            return new BreakMemory(0, $length, $this);
        }
        $bytes = new HeldMemory(str_repeat("\0", $length));

        return new BreakMemory($bytes->address, $length, $bytes);
    }

    public function fit(string $text, array $runs, BreakMemory $breaks, BreakValues $values, float $width): array
    {
        $this->counted('fit');

        return $text === '' ? [] : [strlen($text)];
    }

    public function reach(ShapedRun $run, int $from, int $at, BreakMemory $stops, int $stop): float
    {
        $this->counted('reach');

        return (float) ($at - $from);
    }

    public function stop(ShapedRun $run, int $from, int $to, float $distance, BreakMemory $stops, int $stop): array
    {
        $this->counted('stop');

        return [$from, true];
    }

    public function around(BreakMemory $stops, int $stop, int $at): array
    {
        $this->counted('around');

        return [$at, max(0, $at - 1), min($stops->length, $at + 1)];
    }

    public function place(ShapedRun $run, int $from, int $to, FontFace $face, float $size, float $x, float $y): GlyphRun
    {
        $this->counted('place');
        $this->placed[] = [$from, $to, $face->source()->key(), $size, $x, $y];

        return $this->run($face, $size);
    }

    public function lacking(GlyphRun $run, ?float $maskSize): array
    {
        $this->counted('lacking');

        return $this->lacking;
    }

    public function keepOutline(FontFace $face, int $glyph, OutlineMemory $outline): void
    {
        $this->counted('keepOutline');
        $this->kept[] = [$glyph, null];
    }

    public function keepMask(FontFace $face, int $glyph, float $size, GlyphMask $mask): void
    {
        $this->counted('keepMask');
        $this->kept[] = [$glyph, $size];
    }

    public function outline(GlyphRun $run, FillRule $rule): ?PathMemory
    {
        $this->counted("outline {$rule->value}");

        return $this->outline;
    }

    public function mask(GlyphRun $run, float $scale, MaskDepth $depth): GlyphMask
    {
        $this->counted('mask');

        return $this->mask ?? new GlyphMask(0, 1, 1, $depth->value, 0, 0, $depth, 255, $this);
    }

    public function ink(GlyphRun $run): ?array
    {
        $this->counted('ink');

        return $this->ink;
    }
}
