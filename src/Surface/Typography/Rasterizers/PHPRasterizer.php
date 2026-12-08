<?php

namespace Surface\Typography\Rasterizers;

use FFI;
use FFI\CData;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\Rasterizer;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\Typography\Drivers\PHP\PHPMemory;
use Surface\Typography\Drivers\PHP\PHPOwned;
use Surface\Typography\Drivers\PHP\PHPOutline;

/**
 * The rasterizer in PHP, for development: the c rasterizer's steps a pixel at a time, in IEEE double where they are
 * not in integers, each in the order written, so the two answer the same bytes. It writes coverage into memory it
 * allocates through FFI.
 */
final class PHPRasterizer implements Rasterizer
{
    /** The most pixels a glyph's coverage is across or down. */
    private const int SIDE = 16384;

    /** The most segments one curve is cut into. */
    private const int PIECES = 1024;

    /** @throws TypographyException When the ffi extension is not loaded. */
    public function __construct()
    {
        PHPMemory::ffi();
    }

    public function cover(OutlineMemory $outline, float $pixelsPerEm, int $phase): ?GlyphMask
    {
        if (! is_finite($pixelsPerEm) || $pixelsPerEm <= 0.0) {
            throw new TypographyException('Pixels to the em are a finite number above 0.');
        }
        if ($phase < 0 || $phase > 3) {
            throw new TypographyException("A phase is 0 to 3 quarters of a pixel, got {$phase}.");
        }
        $glyph = PHPOutline::over($outline);
        $box = $glyph->box();
        if (is_null($box)) {
            return null;
        }
        $s = $pixelsPerEm / (float) $glyph->unit();
        $ox = (float) $phase * 0.25;
        $left = (int) floor($ox + (float) $box[0] * $s);
        $top = (int) floor(0.0 - (float) $box[3] * $s);
        $right = (int) ceil($ox + (float) $box[2] * $s);
        $bottom = (int) ceil(0.0 - (float) $box[1] * $s);
        if ($right - $left <= 0 || $bottom - $top <= 0) {
            return null;
        }
        if ($right - $left > self::SIDE || $bottom - $top > self::SIDE) {
            throw new TypographyException('A glyph\'s coverage would be more than '.self::SIDE.' pixels across or down.');
        }
        [$lines, $count] = $this->flatten($glyph, $ox, $s, (float) $left, (float) $top);
        $width = $right - $left;
        $height = $bottom - $top;
        $bytes = PHPMemory::owned('uint8_t', $width * $height);
        if (! $this->rows($lines, $count, $width, $height, $glyph->evenOdd(), $bytes)) {
            return null;
        }

        return $this->mask($bytes, $width, $height, 1, $left, $top);
    }

    public function enlarge(GlyphMask $pixels, float $scale): ?GlyphMask
    {
        if (! is_finite($scale) || $scale <= 0.0) {
            throw new TypographyException('A scale is a finite number above 0.');
        }
        if ($pixels->depth !== MaskDepth::ONE_BYTE) {
            throw new TypographyException('A face\'s pixels are enlarged one byte a pixel.');
        }
        if ($pixels->width === 0 || $pixels->height === 0) {
            return null;
        }
        $l2 = (int) ceil((float) $pixels->left * $scale - 0.5);
        $r2 = (int) ceil((float) ($pixels->left + $pixels->width) * $scale - 0.5);
        $t2 = (int) ceil((float) $pixels->top * $scale - 0.5);
        $b2 = (int) ceil((float) ($pixels->top + $pixels->height) * $scale - 0.5);
        if ($r2 - $l2 <= 0 || $b2 - $t2 <= 0) {
            return null;
        }
        if ($r2 - $l2 > self::SIDE || $b2 - $t2 > self::SIDE) {
            throw new TypographyException('A glyph\'s coverage would be more than '.self::SIDE.' pixels across or down.');
        }
        $w = $r2 - $l2;
        $h = $b2 - $t2;
        $bytes = PHPMemory::owned('uint8_t', $w * $h);
        $from = PHPMemory::at($pixels->address, 'uint8_t');
        $full = $pixels->full;
        $any = false;
        for ($v = 0; $v < $h; $v++) {
            $j = (int) floor(((float) ($t2 + $v) + 0.5) / $scale) - $pixels->top;
            $j = $j < 0 ? 0 : ($j > $pixels->height - 1 ? $pixels->height - 1 : $j);
            for ($u = 0; $u < $w; $u++) {
                $i = (int) floor(((float) ($l2 + $u) + 0.5) / $scale) - $pixels->left;
                $i = $i < 0 ? 0 : ($i > $pixels->width - 1 ? $pixels->width - 1 : $i);
                $value = intdiv($from[$j * $pixels->stride + $i] * 255 + intdiv($full, 2), $full);
                $bytes[$v * $w + $u] = $value > 255 ? 255 : $value;
                $any = $any || $value > 0;
            }
        }

        return $any ? $this->mask($bytes, $w, $h, 1, $l2, $t2) : null;
    }

    public function image(int $width, int $height, MaskDepth $depth): GlyphMask
    {
        if ($width < 0 || $height < 0 || $width > 4 * self::SIDE || $height > 4 * self::SIDE) {
            throw new TypographyException('An image of coverage is 0 to '.(4 * self::SIDE)." pixels across and down, got {$width} by {$height}.");
        }

        return $this->mask(PHPMemory::owned('uint8_t', $width * $height * $depth->value), $width, $height, $depth->value, 0, 0);
    }

    public function add(GlyphMask $image, GlyphMask $coverage, int $x, int $y): void
    {
        if ($image->width === 0 || $image->height === 0 || $coverage->width === 0 || $coverage->height === 0) {
            return;
        }
        $to = PHPMemory::at($image->address, 'uint8_t');
        $from = PHPMemory::at($coverage->address, 'uint8_t');
        $depth = $image->depth->value;
        $coverageDepth = $coverage->depth->value;
        for ($j = 0; $j < $coverage->height; $j++) {
            $ty = $y + $coverage->top + $j;
            if ($ty < 0 || $ty >= $image->height) {
                continue;
            }
            for ($i = 0; $i < $coverage->width; $i++) {
                $tx = $x + $coverage->left + $i;
                if ($tx < 0 || $tx >= $image->width) {
                    continue;
                }
                $at = $ty * $image->stride + $tx * $depth;
                $sum = $to[$at] + $from[$j * $coverage->stride + $i * $coverageDepth];
                $sum = $sum > 255 ? 255 : $sum;
                for ($b = 0; $b < $depth; $b++) {
                    $to[$at + $b] = $sum;
                }
            }
        }
    }

    /** Coverage in memory the rasterizer allocated, full at 255. */
    private function mask(CData $bytes, int $width, int $height, int $depth, int $left, int $top): GlyphMask
    {
        $owner = new PHPOwned($bytes);

        return new GlyphMask(PHPMemory::first($bytes, 'uint8_t'), $width, $height, $width * $depth, $left, $top, MaskDepth::from($depth), 255, $owner);
    }

    /**
     * The outline's segments as lines from (left, top): a quadratic curve cut into ceil(sqrt(4 d)) pieces and a cubic
     * one into ceil(sqrt(6 d)), d the length of its largest second difference, at most 1024.
     *
     * @return array{CData, int} double, four to a line, and how many lines
     */
    private function flatten(PHPOutline $glyph, float $ox, float $s, float $left, float $top): array
    {
        $room = 256;
        $count = 0;
        $lines = PHPMemory::owned('double', 4 * $room);
        $current = $start = [0.0, 0.0];
        $add = static function (array $a, array $b) use (&$lines, &$room, &$count, $left, $top): void {
            if ($count === $room) {
                $room *= 2;
                $larger = PHPMemory::owned('double', 4 * $room);
                FFI::memcpy($larger, $lines, 32 * $count);
                $lines = $larger;
            }
            $at = 4 * $count++;
            $lines[$at] = $a[0] - $left;
            $lines[$at + 1] = $a[1] - $top;
            $lines[$at + 2] = $b[0] - $left;
            $lines[$at + 3] = $b[1] - $top;
        };
        $glyph->walk(
            $ox,
            0.0,
            $s,
            static function (float $x, float $y) use (&$current, &$start): void {
                $current = $start = [$x, $y];
            },
            static function (float $x, float $y) use (&$current, $add): void {
                $add($current, [$x, $y]);
                $current = [$x, $y];
            },
            static function (float $cx, float $cy, float $x, float $y) use (&$current, $add): void {
                $p0 = $current;
                $previous = $p0;
                $dx = ($p0[0] - 2.0 * $cx) + $x;
                $dy = ($p0[1] - 2.0 * $cy) + $y;
                $n = self::pieces(sqrt($dx * $dx + $dy * $dy), 4.0);
                for ($i = 1; $i <= $n; $i++) {
                    if ($i === $n) {
                        $q = [$x, $y];
                    } else {
                        $t = (float) $i / (float) $n;
                        $u = 1.0 - $t;
                        $q = [
                            (($u * $u) * $p0[0] + ((2.0 * $u) * $t) * $cx) + ($t * $t) * $x,
                            (($u * $u) * $p0[1] + ((2.0 * $u) * $t) * $cy) + ($t * $t) * $y,
                        ];
                    }
                    $add($previous, $q);
                    $previous = $q;
                }
                $current = [$x, $y];
            },
            static function (float $c1x, float $c1y, float $c2x, float $c2y, float $x, float $y) use (&$current, $add): void {
                $p0 = $current;
                $previous = $p0;
                $ax = ($p0[0] - 2.0 * $c1x) + $c2x;
                $ay = ($p0[1] - 2.0 * $c1y) + $c2y;
                $bx = ($c1x - 2.0 * $c2x) + $x;
                $by = ($c1y - 2.0 * $c2y) + $y;
                $da = sqrt($ax * $ax + $ay * $ay);
                $db = sqrt($bx * $bx + $by * $by);
                $n = self::pieces($da > $db ? $da : $db, 6.0);
                for ($i = 1; $i <= $n; $i++) {
                    if ($i === $n) {
                        $q = [$x, $y];
                    } else {
                        $t = (float) $i / (float) $n;
                        $u = 1.0 - $t;
                        $q = [
                            ((((($u * $u) * $u) * $p0[0] + ((((3.0 * $u) * $u) * $t) * $c1x)) + ((((3.0 * $u) * $t) * $t) * $c2x)) + (($t * $t) * $t) * $x),
                            ((((($u * $u) * $u) * $p0[1] + ((((3.0 * $u) * $u) * $t) * $c1y)) + ((((3.0 * $u) * $t) * $t) * $c2y)) + (($t * $t) * $t) * $y),
                        ];
                    }
                    $add($previous, $q);
                    $previous = $q;
                }
                $current = [$x, $y];
            },
            static function () use (&$current, &$start, $add): void {
                $add($current, $start);
                $current = $start;
            },
        );

        return [$lines, $count];
    }

    private static function pieces(float $d, float $factor): int
    {
        $n = ceil(sqrt($d * $factor));
        if (! ($n >= 1.0)) {
            return 1;
        }

        return $n > self::PIECES ? self::PIECES : (int) $n;
    }

    /**
     * Each row's coverage by exact area: the row cut where a line starts, ends or crosses another, each piece's lines
     * in the order of their x at its middle, and each line where the fill rule turns inside or out adding the area
     * left of it, column by column. Answers whether any pixel is covered.
     */
    private function rows(CData $lines, int $lineCount, int $width, int $height, bool $evenOdd, CData $bytes): bool
    {
        $any = false;
        $cell = PHPMemory::owned('double', $width + 1);
        $delta = PHPMemory::owned('double', $width + 1);
        $active = PHPMemory::owned('int32_t', $lineCount);
        $edges = PHPMemory::owned('int32_t', $lineCount);
        $middles = PHPMemory::owned('double', $lineCount);
        for ($r = 0; $r < $height; $r++) {
            $y0 = (float) $r;
            $y1 = (float) ($r + 1);
            FFI::memset($cell, 0, 8 * ($width + 1));
            FFI::memset($delta, 0, 8 * ($width + 1));
            $count = 0;
            for ($e = 0; $e < $lineCount; $e++) {
                if ($lines[4 * $e + 1] !== $lines[4 * $e + 3] && self::low($lines, $e) < $y1 && self::high($lines, $e) > $y0) {
                    $active[$count++] = $e;
                }
            }
            // Where the row is cut, in order: each cut put in after those at or above it.
            $cuts = PHPMemory::owned('double', 2 + 2 * $count + intdiv($count * ($count - 1), 2));
            $pieces = 0;
            $cut = static function (float $y) use ($cuts, &$pieces): void {
                for ($k = $pieces++; $k > 0 && $cuts[$k - 1] > $y; $k--) {
                    $cuts[$k] = $cuts[$k - 1];
                }
                $cuts[$k] = $y;
            };
            $cut($y0);
            $cut($y1);
            for ($i = 0; $i < $count; $i++) {
                $e = $active[$i];
                $si = self::low($lines, $e) > $y0 ? self::low($lines, $e) : $y0;
                $ei = self::high($lines, $e) < $y1 ? self::high($lines, $e) : $y1;
                $cut($si);
                $cut($ei);
                for ($j = $i + 1; $j < $count; $j++) {
                    $f = $active[$j];
                    $sj = self::low($lines, $f) > $y0 ? self::low($lines, $f) : $y0;
                    $ej = self::high($lines, $f) < $y1 ? self::high($lines, $f) : $y1;
                    $a = $si > $sj ? $si : $sj;
                    $b = $ei < $ej ? $ei : $ej;
                    if ($b > $a) {
                        $da = self::xAt($lines, $e, $a) - self::xAt($lines, $f, $a);
                        $db = self::xAt($lines, $e, $b) - self::xAt($lines, $f, $b);
                        if (($da < 0.0 && $db > 0.0) || ($da > 0.0 && $db < 0.0)) {
                            $y = $a + ($b - $a) * ($da / ($da - $db));
                            if ($y > $a && $y < $b) {
                                $cut($y);
                            }
                        }
                    }
                }
            }
            for ($k = 0; $k + 1 < $pieces; $k++) {
                $p = $cuts[$k];
                $q = $cuts[$k + 1];
                if (! ($q > $p)) {
                    continue;
                }
                $h = $q - $p;
                $m = ($p + $q) * 0.5;
                // The lines across the piece, by their x at its middle, then in the outline's order.
                $across = 0;
                for ($i = 0; $i < $count; $i++) {
                    $e = $active[$i];
                    if (self::low($lines, $e) <= $p && self::high($lines, $e) >= $q) {
                        $x = self::xAt($lines, $e, $m);
                        for ($n = $across++; $n > 0 && $middles[$n - 1] > $x; $n--) {
                            $middles[$n] = $middles[$n - 1];
                            $edges[$n] = $edges[$n - 1];
                        }
                        $middles[$n] = $x;
                        $edges[$n] = $e;
                    }
                }
                $w = 0;
                for ($n = 0; $n < $across; $n++) {
                    $e = $edges[$n];
                    $before = $evenOdd ? ($w % 2 !== 0) : ($w !== 0);
                    $w += $lines[4 * $e + 3] > $lines[4 * $e + 1] ? 1 : -1;
                    $after = $evenOdd ? ($w % 2 !== 0) : ($w !== 0);
                    if ($before !== $after) {
                        self::accumulate($cell, $delta, $width, $after ? -1.0 : 1.0, self::xAt($lines, $e, $p), self::xAt($lines, $e, $q), $h);
                    }
                }
            }
            $run = 0.0;
            for ($c = 0; $c < $width; $c++) {
                $run += $delta[$c];
                $v = $run + $cell[$c];
                $byte = $v <= 0.0 ? 0 : ($v >= 1.0 ? 255 : (int) floor($v * 255.0 + 0.5));
                $bytes[$r * $width + $c] = $byte;
                $any = $any || $byte > 0;
            }
        }

        return $any;
    }

    /**
     * Adds $sign times the area left of the line from ($x0, top) to ($x1, top + $h) in each column of the row.
     */
    private static function accumulate(CData $cell, CData $delta, int $width, float $sign, float $x0, float $x1, float $h): void
    {
        $lo = $x0 < $x1 ? $x0 : $x1;
        $hi = $x0 < $x1 ? $x1 : $x0;
        $clo = (int) floor($lo);
        $chi = (int) floor($hi);
        $first = $clo < 0 ? 0 : $clo;
        $last = $chi > $width - 1 ? $width - 1 : $chi;
        if ($clo > 0) {
            $delta[0] += $sign * $h;
            $delta[$clo < $width ? $clo : $width] -= $sign * $h;
        }
        for ($c = $first; $c <= $last; $c++) {
            $cd = (float) $c;
            if ($x1 === $x0) {
                $v = $x0 - $cd;
                $a = $h * ($v < 0.0 ? 0.0 : ($v > 1.0 ? 1.0 : $v));
            } else {
                $a = $h * ((self::g($x1 - $cd) - self::g($x0 - $cd)) / ($x1 - $x0));
            }
            $cell[$c] += $sign * $a;
        }
    }

    /** The integral of min(max(u, 0), 1) from 0 to u. */
    private static function g(float $u): float
    {
        if ($u <= 0.0) {
            return 0.0;
        }
        if ($u <= 1.0) {
            return ($u * $u) * 0.5;
        }

        return $u - 0.5;
    }

    /** Line $e's x at a y. */
    private static function xAt(CData $lines, int $e, float $y): float
    {
        $at = 4 * $e;

        return $lines[$at] + ($lines[$at + 2] - $lines[$at]) * (($y - $lines[$at + 1]) / ($lines[$at + 3] - $lines[$at + 1]));
    }

    /** Line $e's least y. */
    private static function low(CData $lines, int $e): float
    {
        return $lines[4 * $e + 1] < $lines[4 * $e + 3] ? $lines[4 * $e + 1] : $lines[4 * $e + 3];
    }

    /** Line $e's greatest y. */
    private static function high(CData $lines, int $e): float
    {
        return $lines[4 * $e + 1] < $lines[4 * $e + 3] ? $lines[4 * $e + 3] : $lines[4 * $e + 1];
    }
}
