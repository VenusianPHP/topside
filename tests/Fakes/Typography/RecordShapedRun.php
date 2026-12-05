<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use FFI;
use FFI\CData;
use Surface\Contracts\Typography\ShapedRun;
use Surface\NutsAndBolts\ShapedMemory;

/**
 * A shaped run laid in records, as a library keeps its answer: for each glyph six 32-bit integers, its number, its
 * cluster, its x and y advances and its x and y offsets, 24 bytes from one glyph's record to the next.
 */
final class RecordShapedRun implements ShapedRun
{
    private readonly CData $records;

    private readonly ShapedMemory $memory;

    /** @param list<array{int, int, int, int, int, int}> $glyphs each glyph, cluster, x and y advance, x and y offset */
    public function __construct(array $glyphs, int $unit, private readonly int $from, private readonly int $to)
    {
        $ffi = FFI::cdef();
        $this->records = $ffi->new('int32_t['.max(1, 6 * count($glyphs)).']');
        foreach ($glyphs as $i => $glyph) {
            foreach ($glyph as $field => $value) {
                $this->records[6 * $i + $field] = $value;
            }
        }
        $at = $ffi->cast('uintptr_t', $ffi->cast('int32_t*', FFI::addr($this->records)))->cdata;
        $this->memory = new ShapedMemory(count($glyphs), $at, 24, $at + 4, 24, $at + 8, 24, $at + 12, 24, $at + 16, 24, $at + 20, 24, $unit, $this);
    }

    public function from(): int
    {
        return $this->from;
    }

    public function to(): int
    {
        return $this->to;
    }

    public function count(): int
    {
        return $this->memory->count;
    }

    public function memory(): ShapedMemory
    {
        return $this->memory;
    }
}
