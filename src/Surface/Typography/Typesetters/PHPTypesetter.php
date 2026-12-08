<?php

namespace Surface\Typography\Typesetters;

use FFI;
use FFI\CData;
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
use Surface\NutsAndBolts\TypesetRun;
use Surface\Typography\Drivers\PHP\PHPMemory;
use Surface\Typography\Drivers\PHP\PHPOutline;
use Surface\Typography\Drivers\PHP\PHPOwned;
use Surface\Typography\Drivers\PHP\PHPSegments;
use WeakMap;

/**
 * The typesetter in PHP, for development: the c typesetter's steps a glyph at a time, reading and writing glyph
 * memory in place through FFI, what it works out for each byte kept in FFI memory too, in IEEE double where they are not in integers, each in the order written, so the two answer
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
        [$clusters, $step] = PHPMemory::column($m->clusters, $m->clusterStep, $m->count, 'uint32_t');
        [$glyphs, $glyphStep] = PHPMemory::column($m->glyphs, $m->glyphStep, $m->count, 'uint32_t');
        $from = $run->from();
        $length = $run->to() - $from;
        // For each byte of the run: 1 where a cluster starts, 2 where one with a missing glyph does.
        $starts = PHPMemory::owned('uint8_t', $length);
        for ($i = 0; $i < $m->count; $i++) {
            $at = $clusters[$step * $i] - $from;
            if ($at < 0 || $at >= $length) {
                continue;
            }
            if ($glyphs[$glyphStep * $i] === 0) {
                $starts[$at] = 2;
            } elseif ($starts[$at] === 0) {
                $starts[$at] = 1;
            }
        }
        $found = [];
        $first = -1;
        for ($at = 0; $at < $length; $at++) {
            if ($starts[$at] === 2 && $first < 0) {
                $first = $at;
            } elseif ($starts[$at] === 1 && $first >= 0) {
                $found[] = [$from + $first, $from + $at];
                $first = -1;
            }
        }
        if ($first >= 0) {
            $found[] = [$from + $first, $run->to()];
        }

        return $found;
    }

    public function cluster(ShapedRun $run, int $at): array
    {
        $from = $run->from();
        $to = $run->to();
        if ($at < $from || $at >= $to) {
            throw new TypographyException("Byte {$at} does not lie in the run's {$from} up to {$to}.");
        }
        $m = $run->memory();
        [$clusters, $step] = PHPMemory::column($m->clusters, $m->clusterStep, $m->count, 'uint32_t');
        $least = $to;
        $first = $from;
        $end = $to;
        $second = $to;
        for ($i = 0; $i < $m->count; $i++) {
            $cluster = $clusters[$step * $i];
            if ($cluster < $from || $cluster >= $to) {
                continue;
            }
            if ($cluster < $least) {
                $second = $least;
                $least = $cluster;
            } elseif ($cluster > $least && $cluster < $second) {
                $second = $cluster;
            }
            if ($cluster <= $at) {
                $first = max($first, $cluster);
            } else {
                $end = min($end, $cluster);
            }
        }
        // The first cluster starts at the run's first byte, wherever its value is.
        if ($at < $second && $first <= $least) {
            return [$from, $second];
        }

        return [$first, $end];
    }

    public function advance(ShapedRun $run, int $from, int $to): float
    {
        self::within($run, $from, $to);
        $m = $run->memory();
        [$clusters, $step] = PHPMemory::column($m->clusters, $m->clusterStep, $m->count, 'uint32_t');
        [$advances, $advanceStep] = PHPMemory::column($m->xAdvances, $m->xAdvanceStep, $m->count, 'int32_t');
        $sum = 0;
        for ($i = 0; $i < $m->count; $i++) {
            $cluster = $clusters[$step * $i];
            if ($cluster >= $from && $cluster < $to) {
                $sum += $advances[$advanceStep * $i];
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
        $hanging = PHPMemory::owned('uint8_t', $length);
        for ($at = 0; $at < $length;) {
            $first = $at;
            $hangs = in_array(PHPSegments::take($text, $at), Typesetter::HANGING, true) ? 1 : 0;
            for (; $first < $at; $first++) {
                $hanging[$first] = $hangs;
            }
        }
        $widths = PHPMemory::owned('double', $length);
        $sums = PHPMemory::owned('int64_t', $length);
        foreach ($runs as $run) {
            $m = $run->memory();
            [$clusters, $step] = PHPMemory::column($m->clusters, $m->clusterStep, $m->count, 'uint32_t');
            [$advances, $advanceStep] = PHPMemory::column($m->xAdvances, $m->xAdvanceStep, $m->count, 'int32_t');
            FFI::memset($sums, 0, 8 * $length);
            for ($i = 0; $i < $m->count; $i++) {
                $cluster = $clusters[$step * $i];
                if ($cluster < $length) {
                    $sums[$cluster] += $advances[$advanceStep * $i];
                }
            }
            for ($b = 0; $b < $length; $b++) {
                $widths[$b] = $widths[$b] + (float) $sums[$b] / (float) $m->unit;
            }
        }
        $points = PHPMemory::at($breaks->address, 'uint8_t');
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
                $hang = $hanging[$b] === 1 ? $hang + $widths[$b] : 0.0;
                $break = $points[$b];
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

    public function reach(ShapedRun $run, int $from, int $at, BreakMemory $stops, int $stop): float
    {
        self::within($run, $from, $at);
        self::stopsOf($run, $stops, $stop);
        $places = self::places($run, $stops, $stop);

        return ($places[$at - $run->from()] - $places[$from - $run->from()]) / (float) $run->memory()->unit;
    }

    public function stop(ShapedRun $run, int $from, int $to, float $distance, BreakMemory $stops, int $stop): array
    {
        self::within($run, $from, $to);
        self::stopsOf($run, $stops, $stop);
        if (is_nan($distance)) {
            throw new TypographyException('A distance along a run is a number.');
        }
        if ($from === $to) {
            return [$this->around($stops, $stop, $from)[0], true];
        }
        $unit = (float) $run->memory()->unit;
        $places = self::places($run, $stops, $stop);
        $bytes = PHPMemory::at($stops->address, 'uint8_t');
        $base = $run->from();
        $start = $places[$from - $base];
        $distance = max($distance, 0.0);
        // The character the point lies in, or the last of any width, and whether the point is nearer its start.
        $first = $last = -1;
        $leading = false;
        for ($a = $from; $a < $to; $a = $b) {
            for ($b = $a + 1; $b < $to && $bytes[$b - 1] !== $stop; $b++);
            $near = ($places[$a - $base] - $start) / $unit;
            $far = ($places[$b - $base] - $start) / $unit;
            if ($far <= $near) {
                continue;
            }
            $first = $a;
            $last = $b;
            if ($near <= $distance && $distance < $far) {
                $leading = $distance - $near <= $far - $distance;
                break;
            }
        }
        if ($first < 0 || $leading) {
            return [$this->around($stops, $stop, $first < 0 ? $from : $first)[0], true];
        }
        [$here, , $next] = $this->around($stops, $stop, $last);

        return [$here === $last ? $here : $next, false];
    }

    public function around(BreakMemory $stops, int $stop, int $at): array
    {
        self::stopValue($stops, $stop);
        $length = $stops->length;
        if ($at < 0 || $at > $length) {
            throw new TypographyException("Byte {$at} is not within 0 and {$length}.");
        }
        $bytes = PHPMemory::at($stops->address, 'uint8_t');
        for ($here = $at; $here > 0 && $here < $length && $bytes[$here - 1] !== $stop; $here--);
        for ($before = max(0, $here - 1); $before > 0 && $bytes[$before - 1] !== $stop; $before--);
        for ($after = min($length, $at + 1); $after < $length && $bytes[$after - 1] !== $stop; $after++);

        return [$here, $before, $after];
    }

    public function place(ShapedRun $run, int $from, int $to, FontFace $face, float $size, float $x, float $y): GlyphRun
    {
        self::within($run, $from, $to);
        if (! is_finite($x) || ! is_finite($y)) {
            throw new TypographyException("A run's origin is finite, got ({$x}, {$y}).");
        }
        $m = $run->memory();
        [$clusters, $step] = PHPMemory::column($m->clusters, $m->clusterStep, $m->count, 'uint32_t');
        [$numbers, $numberStep] = PHPMemory::column($m->glyphs, $m->glyphStep, $m->count, 'uint32_t');
        [$xOffsets, $xOffsetStep] = PHPMemory::column($m->xOffsets, $m->xOffsetStep, $m->count, 'int32_t');
        [$yOffsets, $yOffsetStep] = PHPMemory::column($m->yOffsets, $m->yOffsetStep, $m->count, 'int32_t');
        [$xAdvances, $xAdvanceStep] = PHPMemory::column($m->xAdvances, $m->xAdvanceStep, $m->count, 'int32_t');
        [$yAdvances, $yAdvanceStep] = PHPMemory::column($m->yAdvances, $m->yAdvanceStep, $m->count, 'int32_t');
        $count = 0;
        for ($i = 0; $i < $m->count; $i++) {
            $cluster = $clusters[$step * $i];
            $count += $cluster >= $from && $cluster < $to ? 1 : 0;
        }
        $glyphs = PHPMemory::owned('uint32_t', $count);
        $positions = PHPMemory::owned('double', 2 * $count);
        $penX = $penY = $n = 0;
        for ($i = 0; $i < $m->count; $i++) {
            $cluster = $clusters[$step * $i];
            if ($cluster < $from || $cluster >= $to) {
                continue;
            }
            $glyphs[$n] = $numbers[$numberStep * $i];
            $positions[2 * $n] = $x + (float) ($penX + $xOffsets[$xOffsetStep * $i]) / (float) $m->unit;
            $positions[2 * $n + 1] = $y - (float) ($penY + $yOffsets[$yOffsetStep * $i]) / (float) $m->unit;
            $penX += $xAdvances[$xAdvanceStep * $i];
            $penY += $yAdvances[$yAdvanceStep * $i];
            $n++;
        }
        $memory = new GlyphMemory(PHPMemory::first($glyphs, 'uint32_t'), PHPMemory::first($positions, 'double'), $count, new PHPOwned([$glyphs, $positions]));

        return new TypesetRun($face, $size, $memory, $this);
    }

    public function lacking(GlyphRun $run, ?float $maskSize): array
    {
        $keep = $this->keep($run->face());
        $memory = $run->memory();
        $glyphs = PHPMemory::at($memory->glyphs, 'uint32_t');
        $lacking = [];
        for ($i = 0; $i < $memory->count; $i++) {
            $glyph = $glyphs[$i];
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
        $glyphs = PHPMemory::at($memory->glyphs, 'uint32_t');
        $positions = PHPMemory::at($memory->positions, 'double');
        $path = $this->paths->path();
        $drawn = false;
        for ($i = 0; $i < $memory->count; $i++) {
            $glyph = $keep->outlines[$glyphs[$i]] ?? null;
            if (is_null($glyph) || $glyph->points() === 0 || $glyph->evenOdd() !== ($rule === FillRule::EVEN_ODD)) {
                continue;
            }
            $glyph->walk(
                $positions[2 * $i],
                $positions[2 * $i + 1],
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
        $memory = $run->memory();
        $glyphs = PHPMemory::at($memory->glyphs, 'uint32_t');
        $positions = PHPMemory::at($memory->positions, 'double');

        return $this->masks->mask(
            $run,
            static fn (int $at): array => [$glyphs[$at], $positions[2 * $at], $positions[2 * $at + 1]],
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
        $glyphs = PHPMemory::at($memory->glyphs, 'uint32_t');
        $positions = PHPMemory::at($memory->positions, 'double');
        $box = null;
        for ($i = 0; $i < $memory->count; $i++) {
            $glyph = $glyphs[$i];
            $px = $positions[2 * $i];
            $py = $positions[2 * $i + 1];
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

    /**
     * Each byte's place in the run, double[], the byte after its last among them, in the run's own units: the advances of
     * the clusters before its own, and its cluster's share for the characters of it before the byte.
     */
    private static function places(ShapedRun $run, BreakMemory $stops, int $stop): CData
    {
        $m = $run->memory();
        [$clusters, $step] = PHPMemory::column($m->clusters, $m->clusterStep, $m->count, 'uint32_t');
        [$advances, $advanceStep] = PHPMemory::column($m->xAdvances, $m->xAdvanceStep, $m->count, 'int32_t');
        $bytes = PHPMemory::at($stops->address, 'uint8_t');
        $from = $run->from();
        $length = $run->to() - $from;
        $starts = PHPMemory::owned('uint8_t', $length + 1);
        $sums = PHPMemory::owned('int64_t', $length + 1);
        for ($i = 0; $i < $m->count; $i++) {
            $at = $clusters[$step * $i] - $from;
            if ($at >= 0 && $at < $length) {
                $starts[$at] = 1;
                $sums[$at] += $advances[$advanceStep * $i];
            }
        }
        $places = PHPMemory::owned('double', $length + 1);
        $sum = 0;
        for ($first = 0; $first < $length; $first = $end) {
            // The first cluster starts at the run's first byte, wherever its value is.
            $value = $first;
            if ($first === 0) {
                for (; $value < $length && $starts[$value] === 0; $value++);
            }
            for ($end = min($length, $value + 1); $end < $length && $starts[$end] === 0; $end++);
            $advance = $sums[$value];
            $parts = 1;
            for ($b = $first + 1; $b < $end; $b++) {
                $parts += $bytes[$from + $b - 1] === $stop ? 1 : 0;
            }
            $part = 0;
            for ($b = $first; $b < $end; $b++) {
                $part += $b > $first && $bytes[$from + $b - 1] === $stop ? 1 : 0;
                $places[$b] = (float) $sum + (float) $advance * (float) $part / (float) $parts;
            }
            $sum += $advance;
        }
        $places[$length] = (float) $sum;

        return $places;
    }

    /** @throws TypographyException When the caret stops are not the run's, or the value is not a byte's. */
    private static function stopsOf(ShapedRun $run, BreakMemory $stops, int $stop): void
    {
        if ($stops->length < $run->to()) {
            throw new TypographyException("Caret stops hold {$stops->length} bytes, need {$run->to()}.");
        }
        self::stopValue($stops, $stop);
    }

    /** @throws TypographyException When the memory has bytes and no address, or the value is not a byte's. */
    private static function stopValue(BreakMemory $stops, int $stop): void
    {
        if ($stops->length > 0 && $stops->address === 0) {
            throw new TypographyException('Caret stops at address 0 hold no bytes.');
        }
        if ($stop < 0 || $stop > 255) {
            throw new TypographyException("A caret stop's byte value is 0 to 255, got {$stop}.");
        }
    }

    /** @throws TypographyException When the range does not lie in the run's. */
    private static function within(ShapedRun $run, int $from, int $to): void
    {
        if ($from < $run->from() || $to > $run->to() || $from > $to) {
            throw new TypographyException("Bytes {$from} up to {$to} do not lie in the run's {$run->from()} up to {$run->to()}.");
        }
    }
}
