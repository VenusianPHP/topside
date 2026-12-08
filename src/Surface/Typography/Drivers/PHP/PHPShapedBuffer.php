<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;
use Surface\NutsAndBolts\ShapedMemory;

/**
 * The glyphs being shaped, one record of FFI memory each: its number, cluster and class, whether a substitution changed
 * it, whether its character is default-ignorable, its advances and offsets in font units, its attachment and its place
 * in a ligature. A font's lookups are held to two bounds: at most maxLength glyphs, and at most opsLeft lookups applied
 * from other lookups. Once either is passed, stop says which and no lookup changes the buffer again. write() puts the
 * finished run in 32-bit memory of its own for ShapedMemory.
 */
final class PHPShapedBuffer
{
    public const int OK = 0;

    /** A substitution would make more than maxLength glyphs. */
    public const int TOO_LONG = 1;

    /** Nested lookups asked for more than opsLeft applications. */
    public const int TOO_DEEP = 2;

    private const string RECORD = 'typedef struct {
        int64_t xAdvance, yAdvance, xOffset, yOffset;
        uint32_t glyph, cluster;
        int32_t attachTo, attachType, ligId, ligComp, klass;
        bool substituted, ignorable;
    } Glyph;';

    private static ?FFI $ffi = null;

    /** Glyph[$room], the first $count of them the buffer's. */
    public CData $items;

    private int $count = 0;

    private int $room;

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
        $this->room = max(1, $characters);
        $this->items = self::records($this->room);
        $this->write(0, 1);
    }

    /** The bound on glyphs and on nested lookup applications for a text of n characters: 64 n, at least 16384. */
    public static function bound(int $characters): int
    {
        return $characters > 256 ? $characters * 64 : 16384;
    }

    /** Puts a glyph after the last. */
    public function add(int $glyph, int $cluster, int $klass, bool $ignorable): void
    {
        $this->reserve($this->count + 1);
        $g = $this->items[$this->count++];
        $g->glyph = $glyph;
        $g->cluster = $cluster;
        $g->klass = $klass;
        $g->ignorable = $ignorable;
    }

    public function count(): int
    {
        return $this->count;
    }

    /**
     * Replaces the glyphs from $pos, $remove of them, with $copies copies of the first. False, and nothing changed, when
     * the buffer has stopped, or when it would grow past maxLength, which stops it.
     */
    public function splice(int $pos, int $remove, int $copies): bool
    {
        if ($pos + $remove > $this->count || $this->stop !== self::OK) {
            return false;
        }
        $count = $this->count - $remove + $copies;
        if ($count > $this->maxLength && $copies > $remove) {
            $this->stop = self::TOO_LONG;

            return false;
        }
        $this->reserve($count);
        $after = $this->count - $pos - $remove;
        if ($after > 0 && $copies !== $remove) {
            $rest = self::records($after);
            FFI::memcpy($rest, $this->items + ($pos + $remove), $after * FFI::sizeof($this->items[0]));
            FFI::memcpy($this->items + ($pos + $copies), $rest, $after * FFI::sizeof($this->items[0]));
        }
        for ($i = 1; $i < $copies; $i++) {
            $this->items[$pos + $i] = $this->items[$pos];
        }
        $this->count = $count;

        return true;
    }

    /** Puts the glyphs in the opposite order. */
    public function reverse(): void
    {
        $reversed = self::records($this->room);
        for ($i = 0; $i < $this->count; $i++) {
            $reversed[$i] = $this->items[$this->count - 1 - $i];
        }
        $this->items = $reversed;
    }

    /** Gives each default-ignorable character's glyph that no substitution changed the number $space, or takes it out when that is 0. */
    public function hide(int $space): void
    {
        $kept = 0;
        for ($i = 0; $i < $this->count; $i++) {
            $g = $this->items[$i];
            if ($g->ignorable && ! $g->substituted) {
                if ($space === 0) {
                    continue;
                }
                $g->glyph = $space;
            }
            if ($kept !== $i) {
                $this->items[$kept] = $g;
            }
            $kept++;
        }
        $this->count = $kept;
    }

    /** The first glyph from $from on that the lookup flag does not skip, or -1. */
    public function next(PHPOpenTypeLayout $gdef, int $flag, int $markSet, int $from): int
    {
        $count = $this->count;
        for ($i = $from; $i < $count; $i++) {
            if (! $gdef->skip($flag, $markSet, $this->items[$i]->glyph, $this->items[$i]->klass)) {
                return $i;
            }
        }

        return -1;
    }

    /** The last glyph from $from back that the lookup flag does not skip, or -1. */
    public function prev(PHPOpenTypeLayout $gdef, int $flag, int $markSet, int $from): int
    {
        $count = $this->count;
        if ($count === 0) {
            return -1;
        }
        for ($i = min($from, $count - 1); $i >= 0; $i--) {
            if (! $gdef->skip($flag, $markSet, $this->items[$i]->glyph, $this->items[$i]->klass)) {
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
            if ($cur < 0 || ! self::matches($this->items[$cur]->glyph, $data->u16($at + $i * 2), $kind, $parent, $classDef)) {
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
            if ($next < 0 || ! self::matches($this->items[$next]->glyph, $data->u16($at + $i * 2), $kind, $parent, $classDef)) {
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
            $got = $fmt === 1 ? $this->items[$next]->glyph : PHPOpenTypeLayout::classDef($classDef, $this->items[$next]->glyph);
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
                || PHPOpenTypeLayout::coverage($sub->from($covOff), $this->items[$cur]->glyph) < 0) {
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
        $n = $this->count;
        $glyphs = PHPMemory::owned('uint32_t', $n);
        $clusters = PHPMemory::owned('uint32_t', $n);
        $columns = ['xAdvance' => 'int32_t', 'yAdvance' => 'int32_t', 'xOffset' => 'int32_t', 'yOffset' => 'int32_t'];
        foreach ($columns as $field => $type) {
            $columns[$field] = PHPMemory::owned($type, $n);
        }
        for ($i = 0; $i < $n; $i++) {
            $g = $this->items[$i];
            $glyphs[$i] = $g->glyph;
            $clusters[$i] = $g->cluster;
            foreach ($columns as $field => $column) {
                $v = $g->{$field};
                $scaled = $v >= -0x80000000 && $v <= 0x7FFFFFFF ? self::mulDiv($v, $scale, $unitsPerEm) : PHP_INT_MAX;
                if ($scaled < -0x80000000 || $scaled > 0x7FFFFFFF) {
                    return $i;
                }
                $column[$i] = $scaled;
            }
        }
        $this->glyphs = $glyphs;
        $this->clusters = $clusters;
        $this->xAdvances = $columns['xAdvance'];
        $this->yAdvances = $columns['yAdvance'];
        $this->xOffsets = $columns['xOffset'];
        $this->yOffsets = $columns['yOffset'];

        return null;
    }

    public function memory(int $unit): ShapedMemory
    {
        return new ShapedMemory(
            count: $this->count,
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

    /** Makes room for that many glyphs, what it holds copied natively when it has to move. */
    private function reserve(int $count): void
    {
        if ($count <= $this->room) {
            return;
        }
        $this->room = max($count, 2 * $this->room);
        $larger = self::records($this->room);
        FFI::memcpy($larger, $this->items, $this->count * FFI::sizeof($this->items[0]));
        $this->items = $larger;
    }

    /** That many records, zeroed. */
    private static function records(int $count): CData
    {
        if (is_null(self::$ffi)) {
            PHPMemory::ffi();
            self::$ffi = FFI::cdef(self::RECORD);
        }

        return self::$ffi->new("Glyph[{$count}]");
    }

    /** (|v| * s + upem / 2) / upem with v's sign. */
    private static function mulDiv(int $v, int $scale, int $unitsPerEm): int
    {
        $d = intdiv(abs($v) * $scale + intdiv($unitsPerEm, 2), $unitsPerEm);

        return $v < 0 ? -$d : $d;
    }
}
