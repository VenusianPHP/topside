<?php

namespace Surface\Typography\Drivers\PHP;

use Closure;
use FFI\CData;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\OutlineMemory;

/**
 * One glyph's outline read where its memory lies, in the layout its OutlineMemory says, checked as the c drivers
 * check it, with the box of its points; and the walk that makes its segments, as the c drivers make them, in IEEE
 * double, each step in the order written. kept() copies it first, so it outlives the lent memory it came from.
 */
final class PHPOutline
{
    /** A tag through the tag bits: a point on the curve, a quadratic control point, a cubic one. */
    private const int ON = 1;

    private const int QUADRATIC = 0;

    private const int CUBIC = 2;

    /** Each point's tag byte, where it lies. */
    private ?CData $tags = null;

    /** Each contour's last point number, where it lies. */
    private ?CData $ends = null;

    /** The points where they lie, as coordinates; null where two points are no whole number of them apart. */
    private ?CData $xy = null;

    /** How many coordinates apart two points are. */
    private int $step = 0;

    /** @var array{int, int, int, int}|null min x, min y, max x, max y, in the outline's units, y up */
    private ?array $box = null;

    /** @var list<CData> The copies kept() made, held so the memory outlives the outline. */
    private array $copies = [];

    private function __construct(private OutlineMemory $memory) {}

    /**
     * The outline where it lies, read now: what a face lends is read before the face is asked again.
     *
     * @throws TypographyException When it cannot be what its layout says.
     */
    public static function over(OutlineMemory $memory): self
    {
        $outline = new self($memory);
        $outline->check();

        return $outline;
    }

    /**
     * The outline copied into memory of its own, one native copy for each of its three parts, and checked.
     *
     * @throws TypographyException When it cannot be what its layout says.
     */
    public static function kept(OutlineMemory $memory): self
    {
        $outline = new self($memory);
        $xyBytes = $memory->points > 0 ? ($memory->points - 1) * $memory->pointStep + 2 * $memory->coordinateBytes : 0;
        $xy = PHPMemory::owned('uint8_t', $xyBytes);
        $tags = PHPMemory::owned('uint8_t', $memory->points);
        $ends = PHPMemory::owned('uint8_t', $memory->contours * $memory->endBytes);
        PHPMemory::copy(PHPMemory::first($xy, 'uint8_t'), $memory->xy, $xyBytes);
        PHPMemory::copy(PHPMemory::first($tags, 'uint8_t'), $memory->tags, $memory->points);
        PHPMemory::copy(PHPMemory::first($ends, 'uint8_t'), $memory->ends, $memory->contours * $memory->endBytes);
        $outline->copies = [$xy, $tags, $ends];
        $outline->memory = new OutlineMemory(
            $memory->points, $memory->contours,
            PHPMemory::first($xy, 'uint8_t'), $memory->pointStep, $memory->coordinateBytes,
            PHPMemory::first($tags, 'uint8_t'), $memory->tagBits, $memory->onCurve, $memory->quadratic, $memory->cubic,
            PHPMemory::first($ends, 'uint8_t'), $memory->endBytes,
            $memory->unit, $memory->rule, $outline,
        );
        $outline->check();

        return $outline;
    }

    /** Where it lies now: in its own copy, for one kept(). */
    public function memory(): OutlineMemory
    {
        return $this->memory;
    }

    public function points(): int
    {
        return $this->memory->points;
    }

    public function unit(): int
    {
        return $this->memory->unit;
    }

    public function evenOdd(): bool
    {
        return $this->memory->rule === FillRule::EVEN_ODD;
    }

    /** @return array{int, int, int, int}|null min x, min y, max x, max y, y up; null for an outline of 0 points */
    public function box(): ?array
    {
        return $this->box;
    }

    /** Point $i's x and y. @return array{int, int} */
    public function point(int $i): array
    {
        if (! is_null($this->xy)) {
            return [$this->xy[$i * $this->step], $this->xy[$i * $this->step + 1]];
        }
        $at = $this->memory->xy + $i * $this->memory->pointStep;

        return [PHPMemory::signed($at, $this->memory->coordinateBytes), PHPMemory::signed($at + $this->memory->coordinateBytes, $this->memory->coordinateBytes)];
    }

    /**
     * Walks the contours, each point (x, y) put at ($ox + x * $s, $oy - y * $s): a move for each contour's start, a
     * line or a curve for each point on the curve, two quadratic control points in a row having the point halfway
     * between them on the curve, and a close.
     *
     * @param Closure(float, float): void $move
     * @param Closure(float, float): void $line
     * @param Closure(float, float, float, float): void $quad
     * @param Closure(float, float, float, float, float, float): void $cubic
     * @param Closure(): void $close
     */
    public function walk(float $ox, float $oy, float $s, Closure $move, Closure $line, Closure $quad, Closure $cubic, Closure $close): void
    {
        $first = 0;
        for ($c = 0; $c < $this->memory->contours; $c++) {
            $last = $this->ends[$c];
            if ($this->tag($first) === self::ON) {
                $start = $this->put($first, $ox, $oy, $s);
                $from = $first + 1;
                $to = $last;
            } elseif ($this->tag($last) === self::ON) {
                $start = $this->put($last, $ox, $oy, $s);
                $from = $first;
                $to = $last - 1;
            } else {
                $start = self::mid($this->put($last, $ox, $oy, $s), $this->put($first, $ox, $oy, $s));
                $from = $first;
                $to = $last;
            }
            $move($start[0], $start[1]);
            $pend = 0;
            $q = $c1 = $c2 = [0.0, 0.0];
            for ($i = $from; $i <= $to; $i++) {
                $p = $this->put($i, $ox, $oy, $s);
                switch ($this->tag($i)) {
                    case self::ON:
                        if ($pend === 1) {
                            $quad($q[0], $q[1], $p[0], $p[1]);
                        } elseif ($pend === 3) {
                            $cubic($c1[0], $c1[1], $c2[0], $c2[1], $p[0], $p[1]);
                        } else {
                            $line($p[0], $p[1]);
                        }
                        $pend = 0;
                        break;
                    case self::QUADRATIC:
                        if ($pend === 1) {
                            $m = self::mid($q, $p);
                            $quad($q[0], $q[1], $m[0], $m[1]);
                        }
                        $q = $p;
                        $pend = 1;
                        break;
                    default:
                        if ($pend === 0) {
                            $c1 = $p;
                            $pend = 2;
                        } else {
                            $c2 = $p;
                            $pend = 3;
                        }
                }
            }
            if ($pend === 1) {
                $quad($q[0], $q[1], $start[0], $start[1]);
            } elseif ($pend === 3) {
                $cubic($c1[0], $c1[1], $c2[0], $c2[1], $start[0], $start[1]);
            }
            $close();
            $first = $last + 1;
        }
    }

    /** @return array{float, float} */
    private function put(int $i, float $ox, float $oy, float $s): array
    {
        [$x, $y] = $this->point($i);

        return [$ox + (float) $x * $s, $oy - (float) $y * $s];
    }

    /**
     * @param array{float, float} $a
     * @param array{float, float} $b
     * @return array{float, float}
     */
    private static function mid(array $a, array $b): array
    {
        return [($a[0] + $b[0]) * 0.5, ($a[1] + $b[1]) * 0.5];
    }

    /**
     * Point $i's tag, as ON, QUADRATIC or CUBIC.
     *
     * @throws TypographyException When it is none of the three.
     */
    private function tag(int $i): int
    {
        $tag = $this->tags[$i] & $this->memory->tagBits;

        return match ($tag) {
            $this->memory->onCurve => self::ON,
            $this->memory->quadratic => self::QUADRATIC,
            $this->memory->cubic => self::CUBIC,
            default => throw new TypographyException("Point {$i}'s tag, {$tag} through the tag bits, is none of the three."),
        };
    }

    /** Reads the tags, the ends and the box, refusing as the c drivers refuse. */
    private function check(): void
    {
        $m = $this->memory;
        if ($m->points === 0) {
            if ($m->contours !== 0) {
                throw new TypographyException("An outline of no points has {$m->contours} contours.");
            }

            return;
        }
        if ($m->contours === 0) {
            throw new TypographyException("An outline of {$m->points} points has no contour.");
        }
        $this->tags = PHPMemory::at($m->tags, 'uint8_t');
        $this->ends = PHPMemory::at($m->ends, match ($m->endBytes) { 1 => 'uint8_t', 2 => 'uint16_t', default => 'uint32_t' });
        if ($m->pointStep % $m->coordinateBytes === 0) {
            $this->xy = PHPMemory::at($m->xy, match ($m->coordinateBytes) { 1 => 'int8_t', 2 => 'int16_t', 4 => 'int32_t', default => 'int64_t' });
            $this->step = intdiv($m->pointStep, $m->coordinateBytes);
        }
        for ($i = 0; $i < $m->points; $i++) {
            $this->tag($i);
            [$x, $y] = $this->point($i);
            $this->box = is_null($this->box) ? [$x, $y, $x, $y] : [min($x, $this->box[0]), min($y, $this->box[1]), max($x, $this->box[2]), max($y, $this->box[3])];
        }
        $previous = 0;
        for ($c = 0; $c < $m->contours; $c++) {
            $end = $this->ends[$c];
            if (($c > 0 && $end <= $previous) || $end >= $m->points || ($c + 1 === $m->contours && $end !== $m->points - 1)) {
                $lastPoint = $m->points - 1;
                throw new TypographyException("Contour {$c} ends at point {$end}: ends rise one contour after another to the last point, {$lastPoint}.");
            }
            if (! $this->sound($c === 0 ? 0 : $previous + 1, $end)) {
                throw new TypographyException("Contour {$c}'s points do not make segments.");
            }
            $previous = $end;
        }
    }

    /** Whether one contour's tags make segments, by the walk's own steps. */
    private function sound(int $first, int $last): bool
    {
        if ($this->tag($first) === self::ON) {
            [$from, $to] = [$first + 1, $last];
        } elseif ($this->tag($last) === self::ON) {
            [$from, $to] = [$first, $last - 1];
        } elseif ($this->tag($first) === self::QUADRATIC && $this->tag($last) === self::QUADRATIC) {
            [$from, $to] = [$first, $last];
        } else {
            return false;
        }
        $pend = 0;
        for ($i = $from; $i <= $to; $i++) {
            switch ($this->tag($i)) {
                case self::ON:
                    if ($pend === 2) {
                        return false;
                    }
                    $pend = 0;
                    break;
                case self::QUADRATIC:
                    if ($pend === 2 || $pend === 3) {
                        return false;
                    }
                    $pend = 1;
                    break;
                default:
                    if ($pend === 1 || $pend === 3) {
                        return false;
                    }
                    $pend = $pend === 0 ? 2 : 3;
            }
        }

        return $pend !== 2;
    }
}
