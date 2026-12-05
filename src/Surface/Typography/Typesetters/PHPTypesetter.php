<?php

namespace Surface\Typography\Typesetters;

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\PathMaker;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\Rasterizer;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\Typesetter;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\GlyphMemory;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\NutsAndBolts\PathMemory;
use Surface\NutsAndBolts\ShapedMemory;
use Surface\NutsAndBolts\TypesetRun;
use Surface\Typography\Drivers\PHP\PHPMemory;
use Surface\Typography\Drivers\PHP\PHPOutline;
use Surface\Typography\Drivers\PHP\PHPOwned;
use WeakMap;

/**
 * The typesetter in PHP, for development: the c typesetter's steps a glyph at a time, reading and writing glyph
 * memory through FFI, in IEEE double where they are not in integers, each in the order written, so the two answer
 * the same bytes. A kept glyph is copied with one native copy for each part. A run's outline is drawn into a path
 * the PathMaker gives, one call a segment; its coverage is asked of the rasterizer. It visits no pixel.
 */
final class PHPTypesetter implements Typesetter
{
    /** @var WeakMap<FontFace, PHPKeep> */
    private WeakMap $keeps;

    private readonly RunMasks $masks;

    /**
     * @param int $masks the most bytes of coverage it keeps
     *
     * @throws TypographyException When the ffi extension is not loaded.
     */
    public function __construct(private readonly PathMaker $paths, Rasterizer $rasterizer, int $masks)
    {
        PHPMemory::ffi();
        $this->keeps = new WeakMap();
        $this->masks = new RunMasks($rasterizer, $masks);
    }

    public function missing(ShapedRun $run): array
    {
        $m = $run->memory();
        $clusters = [];
        for ($i = 0; $i < $m->count; $i++) {
            $clusters[] = self::cluster($m, $i);
        }
        sort($clusters, SORT_NUMERIC);
        $found = [];
        for ($i = 0; $i < $m->count; $i++) {
            if (self::glyph($m, $i) === 0) {
                $cluster = self::cluster($m, $i);
                $found[] = [$cluster, self::nextCluster($clusters, $cluster, $run->to())];
            }
        }
        usort($found, static fn (array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
        $merged = [];
        foreach ($found as $range) {
            $last = count($merged) - 1;
            if ($last >= 0 && $range[0] <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $range[1]);

                continue;
            }
            $merged[] = $range;
        }

        return $merged;
    }

    public function advance(ShapedRun $run, int $from, int $to): float
    {
        self::within($run, $from, $to);
        $m = $run->memory();
        $sum = 0;
        for ($i = 0; $i < $m->count; $i++) {
            $cluster = self::cluster($m, $i);
            if ($cluster >= $from && $cluster < $to) {
                $sum += self::signed($m->xAdvances, $m->xAdvanceStep, $i);
            }
        }

        return (float) $sum / (float) $m->unit;
    }

    public function breakMemory(int $length): BreakMemory
    {
        if ($length < 0 || $length > 0xFFFFFFFF) {
            throw new TypographyException("Break memory length is 0 to 4294967295, got {$length}.");
        }
        if ($length === 0) {
            return new BreakMemory(0, 0, new PHPOwned([]));
        }
        $bytes = PHPMemory::owned('uint8_t', $length);

        return new BreakMemory(PHPMemory::first($bytes, 'uint8_t'), $length, new PHPOwned($bytes));
    }

    public function fit(string $text, array $runs, BreakMemory $breaks, BreakValues $values, float $width): array
    {
        if (preg_match('//u', $text) !== 1) {
            throw new TypographyException('A paragraph to fit is UTF-8.');
        }
        if ($breaks->length < strlen($text)) {
            throw new TypographyException("Break memory holds {$breaks->length} bytes, need ".strlen($text).'.');
        }
        if (strlen($text) > 0 && $breaks->address === 0) {
            throw new TypographyException('Break memory with bytes has an address.');
        }
        if (is_nan($width) || $width <= 0.0) {
            throw new TypographyException("A width is a number above 0, got {$width}.");
        }
        $length = strlen($text);
        $hanging = array_fill(0, $length, false);
        for ($at = 0; $at < $length; $at += $bytes) {
            $lead = ord($text[$at]);
            $bytes = $lead < 0x80 ? 1 : ($lead < 0xE0 ? 2 : ($lead < 0xF0 ? 3 : 4));
            for ($k = 0; $k < $bytes && in_array(mb_ord(substr($text, $at, $bytes), 'UTF-8'), Typesetter::HANGING, true); $k++) {
                $hanging[$at + $k] = true;
            }
        }
        $widths = array_fill(0, $length, 0.0);
        foreach ($runs as $run) {
            $m = $run->memory();
            $sums = array_fill(0, $length, 0);
            for ($i = 0; $i < $m->count; $i++) {
                $cluster = self::cluster($m, $i);
                if ($cluster < $length) {
                    $sums[$cluster] += self::signed($m->xAdvances, $m->xAdvanceStep, $i);
                }
            }
            for ($b = 0; $b < $length; $b++) {
                $widths[$b] = $widths[$b] + (float) $sums[$b] / (float) $m->unit;
            }
        }
        $ends = [];
        $start = 0;
        while ($start < $length) {
            $line = 0.0;
            $hang = 0.0;
            $last = -1;
            $end = 0;
            $ended = false;
            for ($b = $start; $b < $length; $b++) {
                $line = $line + $widths[$b];
                $hang = $hanging[$b] ? $hang + $widths[$b] : 0.0;
                $break = PHPMemory::unsigned($breaks->address + $b, 1);
                if ($break === $values->must) {
                    [$end, $ended] = [$line - $hang > $width && $last >= 0 ? $last : $b + 1, true];
                    break;
                }
                if ($break === $values->may) {
                    if ($line - $hang <= $width) {
                        $last = $b + 1;
                    } else {
                        [$end, $ended] = [$last >= 0 ? $last : $b + 1, true];
                        break;
                    }
                }
            }
            if (! $ended) {
                $end = $line - $hang > $width && $last >= 0 ? $last : $length;
            }
            $ends[] = $end;
            $start = $end;
        }

        return $ends;
    }

    public function place(ShapedRun $run, int $from, int $to, FontFace $face, float $size, float $x, float $y): GlyphRun
    {
        self::within($run, $from, $to);
        if (! is_finite($x) || ! is_finite($y)) {
            throw new TypographyException("A run's origin is finite, got ({$x}, {$y}).");
        }
        $m = $run->memory();
        $chosen = [];
        for ($i = 0; $i < $m->count; $i++) {
            $cluster = self::cluster($m, $i);
            if ($cluster >= $from && $cluster < $to) {
                $chosen[] = $i;
            }
        }
        $glyphs = PHPMemory::owned('uint32_t', count($chosen));
        $positions = PHPMemory::owned('double', 2 * count($chosen));
        $penX = $penY = 0;
        foreach ($chosen as $n => $i) {
            $glyphs[$n] = self::glyph($m, $i);
            $positions[2 * $n] = $x + (float) ($penX + self::signed($m->xOffsets, $m->xOffsetStep, $i)) / (float) $m->unit;
            $positions[2 * $n + 1] = $y - (float) ($penY + self::signed($m->yOffsets, $m->yOffsetStep, $i)) / (float) $m->unit;
            $penX += self::signed($m->xAdvances, $m->xAdvanceStep, $i);
            $penY += self::signed($m->yAdvances, $m->yAdvanceStep, $i);
        }
        $memory = new GlyphMemory(PHPMemory::first($glyphs, 'uint32_t'), PHPMemory::first($positions, 'double'), count($chosen), new PHPOwned([$glyphs, $positions]));

        return new TypesetRun($face, $size, $memory, $this);
    }

    public function lacking(GlyphRun $run, ?float $maskSize): array
    {
        $keep = $this->keep($run->face());
        $memory = $run->memory();
        $lacking = [];
        for ($i = 0; $i < $memory->count; $i++) {
            $glyph = PHPMemory::unsigned($memory->glyphs + 4 * $i, 4);
            $kept = is_null($maskSize) ? isset($keep->outlines[$glyph]) : ! is_null($keep->pixels($glyph, $maskSize));
            if (! $kept && ! in_array($glyph, $lacking, true)) {
                $lacking[] = $glyph;
            }
        }

        return $lacking;
    }

    public function keepOutline(FontFace $face, int $glyph, OutlineMemory $outline): void
    {
        $keep = $this->keep($face);
        if (! $keep->hasOutlines) {
            throw new TypographyException("The face {$face->source()->key()} has no outlines to keep.");
        }
        $keep->outlines[$glyph] = PHPOutline::kept($outline);
    }

    public function keepMask(FontFace $face, int $glyph, float $size, GlyphMask $mask): void
    {
        $keep = $this->keep($face);
        if ($keep->hasOutlines) {
            throw new TypographyException("The face {$face->source()->key()} has outlines; its masks are made from them.");
        }
        if ($mask->depth !== MaskDepth::ONE_BYTE) {
            throw new TypographyException('A face\'s pixels are kept one byte a pixel.');
        }
        $bytes = $mask->width > 0 && $mask->height > 0 ? ($mask->height - 1) * $mask->stride + $mask->width : 0;
        $copy = PHPMemory::owned('uint8_t', $bytes);
        PHPMemory::copy(PHPMemory::first($copy, 'uint8_t'), $mask->address, $bytes);
        $keep->pixels[PHPKeep::key($glyph, $size)] = new GlyphMask(
            PHPMemory::first($copy, 'uint8_t'), $mask->width, $mask->height, $mask->stride,
            $mask->left, $mask->top, MaskDepth::ONE_BYTE, $mask->full, new PHPOwned($copy),
        );
    }

    public function outline(GlyphRun $run, FillRule $rule): ?PathMemory
    {
        $keep = $this->keep($run->face());
        if (! $keep->hasOutlines) {
            return null;
        }
        $memory = $run->memory();
        $path = $this->paths->path();
        $drawn = false;
        for ($i = 0; $i < $memory->count; $i++) {
            $glyph = $keep->outlines[PHPMemory::unsigned($memory->glyphs + 4 * $i, 4)] ?? null;
            if (is_null($glyph) || $glyph->points() === 0 || $glyph->evenOdd() !== ($rule === FillRule::EVEN_ODD)) {
                continue;
            }
            $glyph->walk(
                PHPMemory::at($memory->positions + 16 * $i, 'double')[0],
                PHPMemory::at($memory->positions + 16 * $i + 8, 'double')[0],
                $run->size() / (float) $glyph->unit(),
                static fn (float $x, float $y) => $path->moveTo($x, $y),
                static fn (float $x, float $y) => $path->lineTo($x, $y),
                static fn (float $cx, float $cy, float $x, float $y) => $path->quadTo($cx, $cy, $x, $y),
                static fn (float $c1x, float $c1y, float $c2x, float $c2y, float $x, float $y) => $path->cubicTo($c1x, $c1y, $c2x, $c2y, $x, $y),
                static fn () => $path->close(),
            );
            $drawn = true;
        }

        return $drawn ? $path->memory() : null;
    }

    public function mask(GlyphRun $run, float $scale, MaskDepth $depth): GlyphMask
    {
        $keep = $this->keep($run->face());
        $size = $run->size();

        return $this->masks->mask(
            $run,
            $keep,
            $keep->hasOutlines,
            static fn (int $glyph): ?OutlineMemory => ($keep->outlines[$glyph] ?? null)?->memory(),
            static fn (int $glyph): ?GlyphMask => $keep->pixels($glyph, $size),
            $scale,
            $depth,
        );
    }

    public function ink(GlyphRun $run): ?array
    {
        $keep = $this->keep($run->face());
        $memory = $run->memory();
        $size = $run->size();
        $box = null;
        for ($i = 0; $i < $memory->count; $i++) {
            $glyph = PHPMemory::unsigned($memory->glyphs + 4 * $i, 4);
            $px = PHPMemory::at($memory->positions + 16 * $i, 'double')[0];
            $py = PHPMemory::at($memory->positions + 16 * $i + 8, 'double')[0];
            if ($keep->hasOutlines) {
                $outline = $keep->outlines[$glyph] ?? null;
                $points = $outline?->box();
                if (is_null($points)) {
                    continue;
                }
                $s = $size / (float) $outline->unit();
                $glyphBox = [$px + (float) $points[0] * $s, $py - (float) $points[3] * $s, $px + (float) $points[2] * $s, $py - (float) $points[1] * $s];
            } else {
                $pixels = $keep->pixels($glyph, $size);
                if (is_null($pixels) || $pixels->width === 0 || $pixels->height === 0) {
                    continue;
                }
                $glyphBox = [$px + (float) $pixels->left, $py + (float) $pixels->top, $px + (float) ($pixels->left + $pixels->width), $py + (float) ($pixels->top + $pixels->height)];
            }
            $box = is_null($box) ? $glyphBox : [
                $glyphBox[0] < $box[0] ? $glyphBox[0] : $box[0],
                $glyphBox[1] < $box[1] ? $glyphBox[1] : $box[1],
                $glyphBox[2] > $box[2] ? $glyphBox[2] : $box[2],
                $glyphBox[3] > $box[3] ? $glyphBox[3] : $box[3],
            ];
        }

        return $box;
    }

    /** What is kept of a face, made the first time it is asked for and gone with the face. */
    private function keep(FontFace $face): PHPKeep
    {
        return $this->keeps[$face] ??= new PHPKeep($face->outlines());
    }

    /** @throws TypographyException When the range does not lie in the run's. */
    private static function within(ShapedRun $run, int $from, int $to): void
    {
        if ($from < $run->from() || $to > $run->to() || $from > $to) {
            throw new TypographyException("Bytes {$from} up to {$to} do not lie in the run's {$run->from()} up to {$run->to()}.");
        }
    }

    /** @param list<int> $sorted */
    private static function nextCluster(array $sorted, int $cluster, int $to): int
    {
        foreach ($sorted as $c) {
            if ($c > $cluster) {
                return $c;
            }
        }

        return $to;
    }

    private static function glyph(ShapedMemory $m, int $i): int
    {
        return PHPMemory::unsigned($m->glyphs + $i * $m->glyphStep, 4);
    }

    private static function cluster(ShapedMemory $m, int $i): int
    {
        return PHPMemory::unsigned($m->clusters + $i * $m->clusterStep, 4);
    }

    private static function signed(int $address, int $step, int $i): int
    {
        return PHPMemory::signed($address + $i * $step, 4);
    }
}
