<?php

namespace Surface\Typography\Typesetters;

use Closure;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\Rasterizer;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\Typography\Drivers\PHP\PHPMemory;
use WeakMap;

/**
 * A run's coverage put together over a rasterizer's calls, for a typesetter that makes no native call for it: each
 * glyph's coverage made by cover() or enlarge() and kept, image() once, add() once for each glyph. It keeps each
 * glyph's coverage and each run's image under a bound of bytes, the least recently used out first. Its steps are
 * the c typesetter's, in the same order, so the image's bytes are the same.
 */
final class RunMasks
{
    /** @var array<string, array{?GlyphMask, int}> Each kept coverage and its bytes, the least recently used first. */
    private array $kept = [];

    private int $held = 0;

    /** @var WeakMap<object, int> A number for each keep and each run's memory, never reused. */
    private WeakMap $serials;

    private int $serial = 0;

    public function __construct(private readonly Rasterizer $rasterizer, private readonly int $limit)
    {
        $this->serials = new WeakMap();
    }

    /** How many bytes it keeps now. */
    public function held(): int
    {
        return $this->held;
    }

    /**
     * The run's coverage at a scale: each glyph with a kept outline covered at the run's size times the scale pixels
     * to the em, its origin on a quarter of a pixel along the line and a whole one across it; each glyph with kept
     * pixels enlarged on a whole pixel both ways.
     *
     * @param object $keep what the glyphs are kept in, which names them in the keys
     * @param Closure(int): ?OutlineMemory $outline a glyph's kept outline, for a face with outlines
     * @param Closure(int): ?GlyphMask $pixels a glyph's kept pixels at the run's size, for a face without
     *
     * @throws TypographyException When the rasterizer refuses.
     */
    public function mask(GlyphRun $run, object $keep, bool $outlines, Closure $outline, Closure $pixels, float $scale, MaskDepth $depth): GlyphMask
    {
        $size = $run->size();
        $memory = $run->memory();
        $runKey = 'r'.$this->serialOf($memory->owner).':'.$depth->value.':'.self::bits($size).':'.self::bits($scale).':'.$this->serialOf($keep);
        if (! is_null($found = $this->find($runKey))) {
            return $found;
        }
        $ppem = $size * $scale;
        $placed = [];
        $any = false;
        $left = $top = $right = $bottom = 0;
        $keepSerial = $this->serialOf($keep);
        for ($i = 0; $i < $memory->count; $i++) {
            $glyph = PHPMemory::unsigned($memory->glyphs + 4 * $i, 4);
            $px = PHPMemory::at($memory->positions + 16 * $i, 'double')[0];
            $py = PHPMemory::at($memory->positions + 16 * $i + 8, 'double')[0];
            if ($outlines) {
                $kept = $outline($glyph);
                if (is_null($kept) || $kept->points === 0) {
                    continue;
                }
                $q = (int) floor(4.0 * ($px * $scale) + 0.5);
                $gx = $q >= 0 ? intdiv($q, 4) : -intdiv(-$q + 3, 4);
                $phase = $q - 4 * $gx;
                $gy = (int) floor($py * $scale + 0.5);
                $key = "o{$keepSerial}:{$glyph}:".self::bits($ppem).":{$phase}";
                $cover = $this->made($key, fn () => $this->rasterizer->cover($kept, $ppem, $phase));
            } else {
                $kept = $pixels($glyph);
                if (is_null($kept) || $kept->width === 0 || $kept->height === 0) {
                    continue;
                }
                $gx = (int) floor($px * $scale + 0.5);
                $gy = (int) floor($py * $scale + 0.5);
                $key = "e{$keepSerial}:{$glyph}:".self::bits($size).':'.self::bits($scale);
                $cover = $this->made($key, fn () => $this->rasterizer->enlarge($kept, $scale));
            }
            $placed[] = [$gx, $gy, $cover];
            if (is_null($cover)) {
                continue;
            }
            $l = $gx + $cover->left;
            $t = $gy + $cover->top;
            $r = $l + $cover->width;
            $b = $t + $cover->height;
            if (! $any) {
                [$left, $top, $right, $bottom, $any] = [$l, $t, $r, $b, true];
            } else {
                [$left, $top, $right, $bottom] = [min($l, $left), min($t, $top), max($r, $right), max($b, $bottom)];
            }
        }
        $blank = $this->rasterizer->image($any ? $right - $left : 0, $any ? $bottom - $top : 0, $depth);
        $image = new GlyphMask($blank->address, $blank->width, $blank->height, $blank->stride, $any ? $left : 0, $any ? $top : 0, $depth, $blank->full, $blank->owner);
        foreach ($placed as [$gx, $gy, $cover]) {
            if (! is_null($cover)) {
                $this->rasterizer->add($image, $cover, $gx - $image->left, $gy - $image->top);
            }
        }
        $this->keep($runKey, $image, $image->width * $image->height * $depth->value);

        return $image;
    }

    /** The coverage kept under the key, or made by $make and kept; null for coverage of nothing, kept too. */
    private function made(string $key, Closure $make): ?GlyphMask
    {
        if (array_key_exists($key, $this->kept)) {
            return $this->touch($key);
        }
        $made = $make();
        $this->keep($key, $made, is_null($made) ? 0 : $made->width * $made->height);

        return $made;
    }

    private function find(string $key): ?GlyphMask
    {
        return array_key_exists($key, $this->kept) ? $this->touch($key) : null;
    }

    /** The kept coverage, made the most recently used. */
    private function touch(string $key): ?GlyphMask
    {
        $entry = $this->kept[$key];
        unset($this->kept[$key]);
        $this->kept[$key] = $entry;

        return $entry[0];
    }

    private function keep(string $key, ?GlyphMask $mask, int $bytes): void
    {
        if (array_key_exists($key, $this->kept)) {
            $this->held -= $this->kept[$key][1];
            unset($this->kept[$key]);
        }
        $this->kept[$key] = [$mask, $bytes];
        $this->held += $bytes;
        while ($this->held > $this->limit && $this->kept !== []) {
            $oldest = array_key_first($this->kept);
            $this->held -= $this->kept[$oldest][1];
            unset($this->kept[$oldest]);
        }
    }

    private function serialOf(object $object): int
    {
        return $this->serials[$object] ??= ++$this->serial;
    }

    /** A float's bytes as a key: two sizes that differ in any bit are kept apart. */
    private static function bits(float $value): string
    {
        return bin2hex(pack('e', $value));
    }
}
