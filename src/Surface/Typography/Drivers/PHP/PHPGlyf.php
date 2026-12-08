<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * OpenType 'glyf' and 'loca' outline reader (simple glyphs, composites, point attachment, gvar variations), matching
 * ext-letters' src/glyf.c bit for bit in 26.6 integer font units.
 */
final class PHPGlyf
{
    private function __construct(
        private readonly PHPFontBytes $glyf,
        private readonly PHPFontBytes $loca,
        private readonly bool $longLoca,
        private readonly int $glyphs,
    ) {}

    public static function read(PHPSfnt $sfnt, int $indexToLocFormat, int $glyphs): ?self
    {
        $glyf = $sfnt->table('glyf');
        $loca = $sfnt->table('loca');
        if (is_null($glyf) || is_null($loca)) {
            return null;
        }
        if ($indexToLocFormat !== 0 && $indexToLocFormat !== 1) {
            throw new TypographyException("The 'head' table's 'loca' form is {$indexToLocFormat}; it reads 0 and 1.");
        }
        $longLoca = $indexToLocFormat === 1;
        if (! $loca->fits(0, ($glyphs + 1) * ($longLoca ? 4 : 2))) {
            throw new TypographyException("The 'loca' table's {$loca->length} bytes are short of the offsets of {$glyphs} glyphs.");
        }

        return new self($glyf, $loca, $longLoca, $glyphs);
    }

    /**
     * Loads a glyph outline in 26.6 font units directly into the builder.
     *
     * @param array<string, mixed>|null $gvar
     * @param list<int>|null $normalized
     */
    public function outline(?array $gvar, ?array $normalized, int $glyph, PHPOutlineBuilder $out): void
    {
        $stack = [[
            'glyph' => $glyph,
            'started' => false,
            'parts' => [],
            'next' => 0,
            'startPoint' => 0,
            'basePoints' => 0,
            'pending' => false,
        ]];
        $placed = 0;

        while ($stack !== []) {
            $top = count($stack) - 1;
            $frame = &$stack[$top];
            if (! $frame['started']) {
                $d = $this->glyphData($frame['glyph']);
                if ($d->length === 0) {
                    array_pop($stack);
                    continue;
                }
                $contours = $d->i16(0);
                if (is_null($contours) || $d->length < 10) {
                    throw new TypographyException("Glyph {$frame['glyph']}'s {$d->length} bytes are short of its 10-byte header.");
                }
                if ($contours >= 0) {
                    if ($contours > 0) {
                        $this->readSimple($gvar, $normalized, $frame['glyph'], $d, $contours, $out);
                    }
                    array_pop($stack);
                    continue;
                }
                $frame['started'] = true;
                $frame['startPoint'] = $out->points();
                $frame['parts'] = $this->readComponents($gvar, $normalized, $frame['glyph'], $d);
            }
            if ($frame['pending']) {
                $this->placeComponent($frame['parts'][$frame['next'] - 1], $frame['glyph'], $frame['startPoint'], $frame['basePoints'], $out);
                $frame['pending'] = false;
            }
            if ($frame['next'] === count($frame['parts'])) {
                array_pop($stack);
                continue;
            }
            $child = $frame['parts'][$frame['next']]['glyph'];
            foreach ($stack as $ancestor) {
                if ($ancestor['glyph'] === $child) {
                    throw new TypographyException("Glyph {$glyph}'s components lead back to glyph {$child}.");
                }
            }
            if ($placed === 32767) {
                throw new TypographyException("Glyph {$glyph} places more than 32767 components, the most an outline's points can number.");
            }
            $placed++;
            $frame['next']++;
            $frame['basePoints'] = $out->points();
            $frame['pending'] = true;
            $stack[] = [
                'glyph' => $child,
                'started' => false,
                'parts' => [],
                'next' => 0,
                'startPoint' => 0,
                'basePoints' => 0,
                'pending' => false,
            ];
            unset($frame);
        }
    }

    private function glyphData(int $glyph): PHPFontBytes
    {
        if ($this->longLoca) {
            $a = $this->loca->u32($glyph * 4);
            $b = $this->loca->u32($glyph * 4 + 4);
        } else {
            $a = $this->loca->u16($glyph * 2) * 2;
            $b = $this->loca->u16($glyph * 2 + 2) * 2;
        }
        $sub = $b >= $a ? $this->glyf->sub($a, $b - $a) : null;
        if (is_null($sub)) {
            throw new TypographyException("Glyph {$glyph}'s 'glyf' bytes, {$a} to {$b}, go back or lie past the table's {$this->glyf->length}.");
        }

        return $sub;
    }

    /**
     * @param array<string, mixed>|null $gvar
     * @param list<int>|null $normalized
     */
    private function readSimple(?array $gvar, ?array $normalized, int $glyph, PHPFontBytes $d, int $contours, PHPOutlineBuilder $out): void
    {
        if ($contours >= 0xFFF) {
            throw new TypographyException("Glyph {$glyph} has {$contours} contours; a simple glyph has fewer than 4095.");
        }
        $at = 10;
        $localEnds = PHPMemory::owned('int32_t', $contours);
        for ($c = 0; $c < $contours; $c++, $at += 2) {
            $end = $d->u16($at);
            if (is_null($end) || ($c > 0 && $end <= $localEnds[$c - 1]) || PHPFontBytes::toInt16($end) < 0) {
                throw new TypographyException("Glyph {$glyph}'s contour {$c} ends past its bytes or before the one before it.");
            }
            $localEnds[$c] = $end;
        }
        $n = $localEnds[$contours - 1] + 1;
        $instructions = $d->u16($at);
        if (is_null($instructions) || ! $d->fits($at + 2, $instructions)) {
            throw new TypographyException("Glyph {$glyph}'s instructions lie past its bytes.");
        }
        $at += 2 + $instructions;
        $flags = PHPMemory::owned('uint8_t', $n);
        for ($flagged = 0; $flagged < $n;) {
            $f = $d->u8($at++);
            if (is_null($f)) {
                throw new TypographyException("Glyph {$glyph}'s point flags lie past its bytes.");
            }
            $flags[$flagged++] = $f;
            if (($f & 0x08) !== 0) {
                $repeat = $d->u8($at++);
                if (is_null($repeat) || $flagged + $repeat > $n) {
                    throw new TypographyException("Glyph {$glyph}'s point flags repeat past its points or bytes.");
                }
                for ($r = 0; $r < $repeat; $r++) {
                    $flags[$flagged++] = $f;
                }
            }
        }
        $count = $n + 4;
        $orig = PHPMemory::owned('int64_t', $count * 2);
        $maxFont = intdiv(0x7FFFFFFF, 64);
        $minFont = intdiv(-0x80000000, 64);
        for ($axis = 0; $axis < 2; $axis++) {
            $isShort = $axis === 1 ? 0x04 : 0x02;
            $same = $axis === 1 ? 0x20 : 0x10;
            $val = 0;
            for ($i = 0; $i < $n; $i++) {
                $delta = 0;
                if (($flags[$i] & $isShort) !== 0) {
                    $b = $d->u8($at++);
                    if (is_null($b)) {
                        throw new TypographyException("Glyph {$glyph}'s coordinates lie past its bytes.");
                    }
                    $delta = ($flags[$i] & $same) !== 0 ? $b : -$b;
                } elseif (($flags[$i] & $same) === 0) {
                    $w = $d->i16($at);
                    if (is_null($w)) {
                        throw new TypographyException("Glyph {$glyph}'s coordinates lie past its bytes.");
                    }
                    $at += 2;
                    $delta = $w;
                }
                $val += $delta;
                if ($val > $maxFont || $val < $minFont) {
                    throw new TypographyException("Glyph {$glyph}'s point {$i} lies too far out for 26.6.");
                }
                $orig[$i * 2 + $axis] = $val;
            }
        }
        if (! is_null($normalized)) {
            [$dx, $dy] = PHPVariation::gvarDeltas($gvar, $glyph, $normalized, $count, $orig, $localEnds, $contours);
        } else {
            $dx = $dy = PHPMemory::owned('int64_t', $count);
        }
        $c = 0;
        for ($i = 0; $i < $n; $i++) {
            $px = $orig[$i * 2] * 64 + (($dx[$i] + 0x200) >> 10);
            $py = $orig[$i * 2 + 1] * 64 + (($dy[$i] + 0x200) >> 10);
            if ($px > 0x7FFFFFFF || $px < -0x80000000 || $py > 0x7FFFFFFF || $py < -0x80000000) {
                throw new TypographyException("Glyph {$glyph}'s point {$i} lies too far out for 26.6.");
            }
            if ($out->points() >= 32767) {
                throw new TypographyException("Glyph {$glyph} has more than 32767 points.");
            }
            $out->push($px, $py, ($flags[$i] & 0x01) !== 0 ? PHPOutlineTag::ON->value : PHPOutlineTag::QUADRATIC->value);
            if ($i === $localEnds[$c]) {
                $out->endContour();
                $c++;
            }
        }
    }

    /**
     * @param array<string, mixed>|null $gvar
     * @param list<int>|null $normalized
     * @return list<array{flags: int, glyph: int, arg1: int, arg2: int, xx: int, xy: int, yx: int, yy: int}>
     */
    private function readComponents(?array $gvar, ?array $normalized, int $glyph, PHPFontBytes $d): array
    {
        $at = 10;
        $parts = [];
        do {
            $flags = $d->u16($at);
            $compGlyph = $d->u16($at + 2);
            if (is_null($flags) || is_null($compGlyph)) {
                throw new TypographyException("Glyph {$glyph}'s component ".count($parts).' lies past its bytes.');
            }
            $at += 4;
            if ($compGlyph >= $this->glyphs) {
                throw new TypographyException("Glyph {$glyph}'s component ".count($parts)." is glyph {$compGlyph}, of {$this->glyphs}.");
            }
            $xyArgs = ($flags & 0x0002) !== 0;
            if (($flags & 0x0001) !== 0) {
                $a = $d->u16($at);
                $b = $d->u16($at + 2);
                if (is_null($a) || is_null($b)) {
                    throw new TypographyException("Glyph {$glyph}'s component ".count($parts).' lies past its bytes.');
                }
                $at += 4;
                $arg1 = $xyArgs ? PHPFontBytes::toInt16($a) : $a;
                $arg2 = $xyArgs ? PHPFontBytes::toInt16($b) : $b;
            } else {
                $a = $d->u8($at);
                $b = $d->u8($at + 1);
                if (is_null($a) || is_null($b)) {
                    throw new TypographyException("Glyph {$glyph}'s component ".count($parts).' lies past its bytes.');
                }
                $at += 2;
                $arg1 = $xyArgs ? PHPFontBytes::toInt8($a) : $a;
                $arg2 = $xyArgs ? PHPFontBytes::toInt8($b) : $b;
            }
            $xx = 0x10000;
            $yy = 0x10000;
            $xy = 0;
            $yx = 0;
            $nScale = ($flags & 0x0008) !== 0 ? 1 : (($flags & 0x0040) !== 0 ? 2 : (($flags & 0x0080) !== 0 ? 4 : 0));
            $v = [];
            for ($k = 0; $k < $nScale; $k++, $at += 2) {
                $s = $d->i16($at);
                if (is_null($s)) {
                    throw new TypographyException("Glyph {$glyph}'s component ".count($parts).' lies past its bytes.');
                }
                $v[] = $s;
            }
            if ($nScale === 1) {
                $xx = $yy = $v[0] * 4;
            } elseif ($nScale === 2) {
                $xx = $v[0] * 4;
                $yy = $v[1] * 4;
            } elseif ($nScale === 4) {
                $xx = $v[0] * 4;
                $yx = $v[1] * 4;
                $xy = $v[2] * 4;
                $yy = $v[3] * 4;
            }
            $parts[] = [
                'flags' => $flags,
                'glyph' => $compGlyph,
                'arg1' => $arg1,
                'arg2' => $arg2,
                'xx' => $xx,
                'xy' => $xy,
                'yx' => $yx,
                'yy' => $yy,
            ];
        } while (($flags & 0x0020) !== 0);

        if (! is_null($normalized) && ! is_null($gvar)) {
            $nParts = count($parts);
            $count = $nParts + 4;
            $orig = PHPMemory::owned('int64_t', $count * 2);
            $localEnds = PHPMemory::owned('int32_t', $nParts);
            for ($i = 0; $i < $nParts; $i++) {
                $orig[$i * 2] = $parts[$i]['arg1'];
                $orig[$i * 2 + 1] = $parts[$i]['arg2'];
                $localEnds[$i] = $i;
            }
            [$dx, $dy] = PHPVariation::gvarDeltas($gvar, $glyph, $normalized, $count, $orig, $localEnds, $nParts);
            for ($i = 0; $i < $nParts; $i++) {
                if (($parts[$i]['flags'] & 0x0002) !== 0) {
                    $parts[$i]['arg1'] = PHPFontBytes::toInt16($parts[$i]['arg1'] + (($dx[$i] + 0x8000) >> 16));
                    $parts[$i]['arg2'] = PHPFontBytes::toInt16($parts[$i]['arg2'] + (($dy[$i] + 0x8000) >> 16));
                }
            }
        }

        return $parts;
    }

    /** Integer nearest sqrt(a*a + b*b) for 16.16 values. */
    private static function hypot(int $a, int $b): int
    {
        $s = $a * $a + $b * $b;
        $r = 0;
        $bit = 1 << 62;
        while ($bit > $s) {
            $bit >>= 2;
        }
        while ($bit !== 0) {
            if ($s >= $r + $bit) {
                $s -= $r + $bit;
                $r = ($r >> 1) + $bit;
            } else {
                $r >>= 1;
            }
            $bit >>= 2;
        }

        return $s > $r ? $r + 1 : $r;
    }

    /**
     * @param array{flags: int, glyph: int, arg1: int, arg2: int, xx: int, xy: int, yx: int, yy: int} $c
     */
    private function placeComponent(array $c, int $glyph, int $start, int $base, PHPOutlineBuilder $out): void
    {
        $points = $out->points();
        $scaled = ($c['flags'] & (0x0008 | 0x0040 | 0x0080)) !== 0;
        if ($scaled) {
            for ($p = $base; $p < $points; $p++) {
                $px = $out->x($p);
                $py = $out->y($p);
                $nx = PHPFontBytes::mulFix($px, $c['xx']) + PHPFontBytes::mulFix($py, $c['xy']);
                $ny = PHPFontBytes::mulFix($px, $c['yx']) + PHPFontBytes::mulFix($py, $c['yy']);
                if ($nx > 0x7FFFFFFF || $nx < -0x80000000 || $ny > 0x7FFFFFFF || $ny < -0x80000000) {
                    throw new TypographyException("Glyph {$glyph}'s component of glyph {$c['glyph']} lies too far out for 26.6.");
                }
                $out->setXY($p, $nx, $ny);
            }
        }
        if (($c['flags'] & 0x0002) === 0) {
            $k = $start + $c['arg1'];
            $l = $base + $c['arg2'];
            if ($k >= $base || $l >= $points) {
                throw new TypographyException("Glyph {$glyph}'s component of glyph {$c['glyph']} matches point {$c['arg1']} to point {$c['arg2']}, which it lacks.");
            }
            $x = $out->x($k) - $out->x($l);
            $y = $out->y($k) - $out->y($l);
        } else {
            $x = $c['arg1'];
            $y = $c['arg2'];
            if ($x === 0 && $y === 0) {
                return;
            }
            if ($scaled && ($c['flags'] & 0x0800) !== 0) {
                $x = PHPFontBytes::mulFix($x, self::hypot($c['xx'], $c['xy']));
                $y = PHPFontBytes::mulFix($y, self::hypot($c['yy'], $c['yx']));
            }
            $x *= 64;
            $y *= 64;
        }
        for ($p = $base; $p < $points; $p++) {
            $nx = $out->x($p) + $x;
            $ny = $out->y($p) + $y;
            if ($nx > 0x7FFFFFFF || $nx < -0x80000000 || $ny > 0x7FFFFFFF || $ny < -0x80000000) {
                throw new TypographyException("Glyph {$glyph}'s component of glyph {$c['glyph']} lies too far out for 26.6.");
            }
            $out->setXY($p, $nx, $ny);
        }
    }
}
