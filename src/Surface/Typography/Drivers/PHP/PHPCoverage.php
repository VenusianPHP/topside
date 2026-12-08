<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;

/**
 * The code points a face maps to a glyph, as inclusive ranges in FFI memory: two 32-bit values a range, its start and
 * its end. Ranges are added in any order, and settle() puts them in order, joined where they touch, for has() to search.
 */
final class PHPCoverage
{
    private CData $values;

    private int $room = 16;

    private int $count = 0;

    public function __construct()
    {
        $this->values = PHPMemory::owned('uint32_t', 2 * $this->room);
    }

    /** Adds a range, joined with the last one added where it touches or overlaps it; one that ends before it starts is none. */
    public function add(int $start, int $end): void
    {
        if ($start > $end) {
            return;
        }
        $last = 2 * ($this->count - 1);
        if ($last >= 0 && $start <= $this->values[$last + 1] + 1 && $end >= $this->values[$last]) {
            if ($end > $this->values[$last + 1]) {
                $this->values[$last + 1] = $end;
            }
            if ($start < $this->values[$last]) {
                $this->values[$last] = $start;
            }

            return;
        }
        if ($this->count === $this->room) {
            $this->resize(2 * $this->room);
        }
        $this->values[2 * $this->count] = $start;
        $this->values[2 * $this->count + 1] = $end;
        $this->count++;
    }

    /** Puts the ranges in order, joins those that touch, and lets go of the memory they do not take. */
    public function settle(): self
    {
        $this->sort();
        $kept = 0;
        for ($i = 1; $i < $this->count; $i++) {
            $start = $this->values[2 * $i];
            $end = $this->values[2 * $i + 1];
            if ($start > $this->values[2 * $kept + 1] + 1) {
                $kept++;
                $this->values[2 * $kept] = $start;
                $this->values[2 * $kept + 1] = $end;
            } elseif ($end > $this->values[2 * $kept + 1]) {
                $this->values[2 * $kept + 1] = $end;
            }
        }
        $this->count = min($this->count, $kept + 1);
        $this->resize($this->count);

        return $this;
    }

    /** Whether a range holds the code point, of ranges that are settled. */
    public function has(int $codepoint): bool
    {
        $lo = 0;
        $hi = $this->count;
        while ($lo < $hi) {
            $mid = $lo + intdiv($hi - $lo, 2);
            if ($codepoint < $this->values[2 * $mid]) {
                $hi = $mid;
            } elseif ($codepoint > $this->values[2 * $mid + 1]) {
                $lo = $mid + 1;
            } else {
                return true;
            }
        }

        return false;
    }

    private function resize(int $room): void
    {
        $values = PHPMemory::owned('uint32_t', 2 * $room);
        if ($this->count > 0) {
            FFI::memcpy($values, $this->values, 8 * $this->count);
        }
        $this->values = $values;
        $this->room = $room;
    }

    /** Sorts the ranges by their starts where they lie, by heap; ranges already in order, as a font lists them, are left. */
    private function sort(): void
    {
        $ordered = true;
        for ($i = 1; $i < $this->count && $ordered; $i++) {
            $ordered = $this->values[2 * $i - 2] <= $this->values[2 * $i];
        }
        if ($ordered) {
            return;
        }
        for ($i = intdiv($this->count, 2) - 1; $i >= 0; $i--) {
            $this->sink($i, $this->count);
        }
        for ($last = $this->count - 1; $last > 0; $last--) {
            $this->swap(0, $last);
            $this->sink(0, $last);
        }
    }

    /** Moves range $i down the heap of the first $size ranges, to below every range that starts after it. */
    private function sink(int $i, int $size): void
    {
        while (($child = 2 * $i + 1) < $size) {
            if ($child + 1 < $size && $this->values[2 * $child + 2] > $this->values[2 * $child]) {
                $child++;
            }
            if ($this->values[2 * $i] >= $this->values[2 * $child]) {
                return;
            }
            $this->swap($i, $child);
            $i = $child;
        }
    }

    private function swap(int $i, int $j): void
    {
        [$start, $end] = [$this->values[2 * $i], $this->values[2 * $i + 1]];
        $this->values[2 * $i] = $this->values[2 * $j];
        $this->values[2 * $i + 1] = $this->values[2 * $j + 1];
        $this->values[2 * $j] = $start;
        $this->values[2 * $j + 1] = $end;
    }
}
