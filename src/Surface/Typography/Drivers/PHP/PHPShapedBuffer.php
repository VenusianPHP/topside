<?php

namespace Surface\Typography\Drivers\PHP;

use FFI\CData;
use Surface\NutsAndBolts\ShapedMemory;

/**
 * The glyphs being shaped, as the c shaper keeps them: each glyph's number, cluster, character, class, whether a
 * substitution changed it, whether its character is default-ignorable, its advances and offsets in font units as PHP
 * integers, its attachment and its place in a ligature. A font's lookups are held to two bounds: at most maxLength
 * glyphs, and at most opsLeft lookups applied from other lookups. Once either is passed, stop says which and no lookup
 * changes the buffer again. write() puts the finished run in 32-bit memory of its own for ShapedMemory.
 *
 * @phpstan-type Glyph array{
 *     glyph: int,
 *     cluster: int,
 *     cp: int,
 *     klass: int,
 *     substituted: bool,
 *     ignorable: bool,
 *     xAdvance: int,
 *     yAdvance: int,
 *     xOffset: int,
 *     yOffset: int,
 *     attachTo: int,
 *     attachType: int,
 *     ligId: int,
 *     ligComp: int,
 * }
 */
final class PHPShapedBuffer
{
    public const int OK = 0;

    /** A substitution would make more than maxLength glyphs. */
    public const int TOO_LONG = 1;

    /** Nested lookups asked for more than opsLeft applications. */
    public const int TOO_DEEP = 2;

    /** @var list<Glyph> */
    public array $items = [];

    public int $nextLigId = 0;

    public int $stop = self::OK;

    public int $maxLength;

    public int $opsLeft;

    private CData $glyphs;

    private CData $clusters;

    private CData $xAdvances;

    private CData $yAdvances;

    private CData $xOffsets;

    private CData $yOffsets;

    /** @param int $characters the characters of the range, which set both bounds */
    public function __construct(int $characters, public readonly bool $rtl)
    {
        $this->maxLength = self::bound($characters);
        $this->opsLeft = self::bound($characters);
        $this->write(0, 1);
    }

    /** The bound on glyphs and on nested lookup applications for a text of n characters: 64 n, at least 16384. */
    public static function bound(int $characters): int
    {
        return $characters > 256 ? $characters * 64 : 16384;
    }

    /** @return Glyph */
    public static function glyph(int $glyph, int $cluster, int $cp, int $klass, bool $ignorable): array
    {
        return [
            'glyph' => $glyph,
            'cluster' => $cluster,
            'cp' => $cp,
            'klass' => $klass,
            'substituted' => false,
            'ignorable' => $ignorable,
            'xAdvance' => 0,
            'yAdvance' => 0,
            'xOffset' => 0,
            'yOffset' => 0,
            'attachTo' => 0,
            'attachType' => 0,
            'ligId' => 0,
            'ligComp' => 0,
        ];
    }

    public function count(): int
    {
        return count($this->items);
    }

    /**
     * Replaces the glyphs from $pos, $remove of them, with $insert. False, and nothing changed, when the buffer has
     * stopped, or when it would grow past maxLength, which stops it.
     *
     * @param list<Glyph> $insert
     */
    public function splice(int $pos, int $remove, array $insert): bool
    {
        $count = count($this->items);
        if ($pos > $count || $pos + $remove > $count || $this->stop !== self::OK) {
            return false;
        }
        $add = count($insert);
        if ($count - $remove + $add > $this->maxLength && $add > $remove) {
            $this->stop = self::TOO_LONG;

            return false;
        }
        array_splice($this->items, $pos, $remove, $insert);

        return true;
    }

    /** The first glyph from $from on that the lookup flag does not skip, or -1. */
    public function next(PHPOpenTypeLayout $gdef, int $flag, int $markSet, int $from): int
    {
        $count = count($this->items);
        for ($i = $from; $i < $count; $i++) {
            if (! $gdef->skip($flag, $markSet, $this->items[$i]['glyph'], $this->items[$i]['klass'])) {
                return $i;
            }
        }

        return -1;
    }

    /** The last glyph from $from back that the lookup flag does not skip, or -1. */
    public function prev(PHPOpenTypeLayout $gdef, int $flag, int $markSet, int $from): int
    {
        $count = count($this->items);
        if ($count === 0) {
            return -1;
        }
        for ($i = min($from, $count - 1); $i >= 0; $i--) {
            if (! $gdef->skip($flag, $markSet, $this->items[$i]['glyph'], $this->items[$i]['klass'])) {
                return $i;
            }
        }

        return -1;
    }

    /**
     * Whether the glyphs before $start, as the flag skips, are those of a backtrack sequence, last first: glyph
     * numbers ($kind 1), classes of $classDef (2) or coverages at offsets from $parent (3), read from $data at $at.
     */
    public function backtrack(
        PHPOpenTypeLayout $gdef,
        int $flag,
        int $markSet,
        int $start,
        PHPFontBytes $parent,
        int $count,
        PHPFontBytes $data,
        int $at,
        int $kind,
        ?PHPFontBytes $classDef,
    ): bool {
        $cur = $start;
        for ($i = 0; $i < $count; $i++) {
            if ($cur <= 0) {
                return false;
            }
            $cur = $this->prev($gdef, $flag, $markSet, $cur - 1);
            if ($cur < 0 || ! self::matches($this->items[$cur]['glyph'], $data->u16($at + $i * 2), $kind, $parent, $classDef)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the glyphs after $after, as the flag skips, are those of a lookahead sequence.
     *
     * @see backtrack()
     */
    public function lookahead(
        PHPOpenTypeLayout $gdef,
        int $flag,
        int $markSet,
        int $after,
        PHPFontBytes $parent,
        int $count,
        PHPFontBytes $data,
        int $at,
        int $kind,
        ?PHPFontBytes $classDef,
    ): bool {
        $cur = $after;
        for ($i = 0; $i < $count; $i++) {
            $next = $this->next($gdef, $flag, $markSet, $cur + 1);
            if ($next < 0 || ! self::matches($this->items[$next]['glyph'], $data->u16($at + $i * 2), $kind, $parent, $classDef)) {
                return false;
            }
            $cur = $next;
        }

        return true;
    }

    private static function matches(int $glyph, ?int $value, int $kind, PHPFontBytes $parent, ?PHPFontBytes $classDef): bool
    {
        if (is_null($value)) {
            return false;
        }
        if ($kind === 1) {
            return $glyph === $value;
        }
        if ($kind === 2) {
            return PHPOpenTypeLayout::classDef($classDef, $glyph) === $value;
        }

        return $value < $parent->length && PHPOpenTypeLayout::coverage($parent->from($value), $glyph) >= 0;
    }

    /**
     * The input glyphs after $pos of a rule of format 1 (glyph numbers) or 2 (classes of $classDef), read from $rule
     * at $at: their places, or null where they do not match.
     *
     * @return ?list<int>
     */
    public function input(
        PHPOpenTypeLayout $gdef,
        int $flag,
        int $markSet,
        int $pos,
        int $fmt,
        ?PHPFontBytes $classDef,
        PHPFontBytes $rule,
        int $at,
        int $count,
    ): ?array {
        $matched = [$pos];
        $cur = $pos;
        for ($k = 1; $k < $count; $k++) {
            $want = $rule->u16($at + ($k - 1) * 2);
            $next = $this->next($gdef, $flag, $markSet, $cur + 1);
            if ($next < 0) {
                return null;
            }
            $got = $fmt === 1 ? $this->items[$next]['glyph'] : PHPOpenTypeLayout::classDef($classDef, $this->items[$next]['glyph']);
            if ($got !== $want) {
                return null;
            }
            $matched[] = $next;
            $cur = $next;
        }

        return $matched;
    }

    /**
     * The input glyphs from $pos of a rule of format 3, each in the coverage at its offset from $sub read at $at:
     * their places, or null where they do not match.
     *
     * @return ?list<int>
     */
    public function coverages(
        PHPOpenTypeLayout $gdef,
        int $flag,
        int $markSet,
        int $pos,
        PHPFontBytes $sub,
        int $at,
        int $count,
    ): ?array {
        $matched = [];
        $cur = $pos;
        for ($k = 0; $k < $count; $k++) {
            if ($k > 0) {
                $cur = $this->next($gdef, $flag, $markSet, $cur + 1);
                if ($cur < 0) {
                    return null;
                }
            }
            $covOff = $sub->u16($at + $k * 2);
            if (is_null($covOff) || $covOff >= $sub->length
                || PHPOpenTypeLayout::coverage($sub->from($covOff), $this->items[$cur]['glyph']) < 0) {
                return null;
            }
            $matched[] = $cur;
        }

        return $matched;
    }

    /**
     * Writes the run into 32-bit memory: each glyph's number and cluster, and its advances and offsets scaled by
     * $scale over $unitsPerEm. Answers the index of the first glyph a value of which, in font units or scaled, lies
     * past 32 bits, with nothing written; else null.
     */
    public function write(int $scale, int $unitsPerEm): ?int
    {
        $n = count($this->items);
        $values = [];
        foreach ($this->items as $i => $g) {
            $row = [];
            foreach ([$g['xAdvance'], $g['yAdvance'], $g['xOffset'], $g['yOffset']] as $v) {
                $scaled = $v >= -0x80000000 && $v <= 0x7FFFFFFF ? self::mulDiv($v, $scale, $unitsPerEm) : PHP_INT_MAX;
                if ($scaled < -0x80000000 || $scaled > 0x7FFFFFFF) {
                    return $i;
                }
                $row[] = $scaled;
            }
            $values[] = $row;
        }
        $this->glyphs = PHPMemory::owned('uint32_t', $n);
        $this->clusters = PHPMemory::owned('uint32_t', $n);
        $this->xAdvances = PHPMemory::owned('int32_t', $n);
        $this->yAdvances = PHPMemory::owned('int32_t', $n);
        $this->xOffsets = PHPMemory::owned('int32_t', $n);
        $this->yOffsets = PHPMemory::owned('int32_t', $n);
        foreach ($this->items as $i => $g) {
            $this->glyphs[$i] = $g['glyph'];
            $this->clusters[$i] = $g['cluster'];
            [$this->xAdvances[$i], $this->yAdvances[$i], $this->xOffsets[$i], $this->yOffsets[$i]] = $values[$i];
        }

        return null;
    }

    public function memory(int $unit): ShapedMemory
    {
        return new ShapedMemory(
            count: count($this->items),
            glyphs: PHPMemory::first($this->glyphs, 'uint32_t'),
            glyphStep: 4,
            clusters: PHPMemory::first($this->clusters, 'uint32_t'),
            clusterStep: 4,
            xAdvances: PHPMemory::first($this->xAdvances, 'int32_t'),
            xAdvanceStep: 4,
            yAdvances: PHPMemory::first($this->yAdvances, 'int32_t'),
            yAdvanceStep: 4,
            xOffsets: PHPMemory::first($this->xOffsets, 'int32_t'),
            xOffsetStep: 4,
            yOffsets: PHPMemory::first($this->yOffsets, 'int32_t'),
            yOffsetStep: 4,
            unit: $unit,
            owner: $this,
        );
    }

    /** (|v| * s + upem / 2) / upem with v's sign, as the c shaper scales a value. */
    private static function mulDiv(int $v, int $scale, int $unitsPerEm): int
    {
        $d = intdiv(abs($v) * $scale + intdiv($unitsPerEm, 2), $unitsPerEm);

        return $v < 0 ? -$d : $d;
    }
}
