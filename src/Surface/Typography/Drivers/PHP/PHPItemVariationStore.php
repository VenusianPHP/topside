<?php

namespace Surface\Typography\Drivers\PHP;

use Surface\Contracts\Typography\TypographyException;

/**
 * OpenType ItemVariationStore and DeltaSetIndexMap, shared by avar v2, MVAR, CFF2 and HVAR.
 */
final class PHPItemVariationStore
{
    /**
     * @param list<array{items: int, words: int, longWords: bool, regions: int, indices: PHPFontBytes, rows: PHPFontBytes, rowSize: int}> $data
     */
    private function __construct(
        public readonly int $axes,
        public readonly int $regionCount,
        public readonly PHPFontBytes $regionList,
        public readonly array $data,
    ) {}

    public static function read(PHPFontBytes $table, int $at, int $axes, string $owner): self
    {
        $format = $table->u16($at);
        $regionOffset = $table->u32($at + 2);
        $dataCount = $table->u16($at + 6);
        if (is_null($format) || is_null($regionOffset) || is_null($dataCount)) {
            throw new TypographyException("The '{$owner}' table's item variation store at byte {$at} lies past its {$table->length} bytes.");
        }
        if ($format !== 1 || $dataCount === 0) {
            throw new TypographyException("The '{$owner}' table's item variation store has format {$format} and {$dataCount} data tables; it reads format 1 with at least one.");
        }
        $list = $table->from($at + $regionOffset);
        $axisCount = is_null($list) ? null : $list->u16(0);
        $regionCount = is_null($list) ? null : $list->u16(2);
        if (is_null($list) || is_null($axisCount) || is_null($regionCount)) {
            throw new TypographyException("The '{$owner}' table's region list lies past its bytes.");
        }
        $regionList = $list->sub(4, $regionCount * $axes * 6);
        if ($axisCount !== $axes || $regionCount >= 32768 || is_null($regionList)) {
            throw new TypographyException("The '{$owner}' table's region list has {$axisCount} axes and {$regionCount} regions; the face has {$axes} axes, and the regions must fit.");
        }
        $data = [];
        for ($i = 0; $i < $dataCount; $i++) {
            $offset = $table->u32($at + 8 + $i * 4);
            $sub = is_null($offset) ? null : $table->from($at + $offset);
            $items = is_null($sub) ? null : $sub->u16(0);
            $words = is_null($sub) ? null : $sub->u16(2);
            $regions = is_null($sub) ? null : $sub->u16(4);
            if (is_null($sub) || is_null($items) || is_null($words) || is_null($regions)) {
                throw new TypographyException("The '{$owner}' table's item variation data {$i} lies past its bytes.");
            }
            $longWords = ($words & 0x8000) !== 0;
            $wordCount = $words & 0x7FFF;
            $rowSize = ($wordCount + $regions) * ($longWords ? 2 : 1);
            $indices = $sub->sub(6, $regions * 2);
            $rows = $sub->sub(6 + $regions * 2, $rowSize * $items);
            if ($wordCount > $regions || $regions > $regionCount || is_null($indices) || is_null($rows)) {
                throw new TypographyException("The '{$owner}' table's item variation data {$i} does not hold its {$items} rows of {$regions} regions.");
            }
            for ($r = 0; $r < $regions; $r++) {
                $region = $indices->u16($r * 2);
                if ($region >= $regionCount) {
                    throw new TypographyException("The '{$owner}' table's item variation data {$i} names region {$region} of {$regionCount}.");
                }
            }
            $data[] = [
                'items' => $items,
                'words' => $wordCount,
                'longWords' => $longWords,
                'regions' => $regions,
                'indices' => $indices,
                'rows' => $rows,
                'rowSize' => $rowSize,
            ];
        }

        return new self($axes, $regionCount, $regionList, $data);
    }

    /**
     * Reads a DeltaSetIndexMap at $at, validating every entry against this store.
     *
     * @return array{count: int, entrySize: int, innerBits: int, entries: PHPFontBytes}
     */
    public function readMap(PHPFontBytes $table, int $at, string $owner): array
    {
        $format = $table->u8($at);
        $entry = $table->u8($at + 1);
        if (is_null($format) || is_null($entry)) {
            throw new TypographyException("The '{$owner}' table's index map lies past its bytes.");
        }
        if ($format === 0) {
            $count = $table->u16($at + 2);
            $start = $at + 4;
        } elseif ($format === 1) {
            $count = $table->u32($at + 2);
            $start = $at + 6;
        } else {
            throw new TypographyException("The '{$owner}' table's index map has format {$format}; it reads 0 and 1.");
        }
        if (is_null($count)) {
            throw new TypographyException("The '{$owner}' table's index map lies past its bytes.");
        }
        if (($entry & 0xC0) !== 0) {
            throw new TypographyException(sprintf("The '%s' table's index map sets reserved bits, 0x%02X.", $owner, $entry));
        }
        $entrySize = (($entry & 0x30) >> 4) + 1;
        $innerBits = ($entry & 0x0F) + 1;
        $entries = $count > 0 ? $table->sub($start, $count * $entrySize) : null;
        if (is_null($entries)) {
            throw new TypographyException("The '{$owner}' table's index map of {$count} entries does not fit in its bytes.");
        }
        $innerMask = (1 << $innerBits) - 1;
        for ($i = 0; $i < $count; $i++) {
            $val = $entries->uint($i * $entrySize, $entrySize);
            if ($val === 0xFFFFFFFF) {
                continue;
            }
            $outer = $val >> $innerBits;
            $inner = $val & $innerMask;
            if ($outer >= count($this->data) || $inner >= $this->data[$outer]['items']) {
                throw new TypographyException("The '{$owner}' table's index map entry {$i} names item {$inner} of data {$outer}, which the store lacks.");
            }
        }

        return ['count' => $count, 'entrySize' => $entrySize, 'innerBits' => $innerBits, 'entries' => $entries];
    }

    /**
     * @param array{count: int, entrySize: int, innerBits: int, entries: PHPFontBytes} $map
     * @return array{int, int} [outer, inner]
     */
    public static function mapEntry(array $map, int $index): array
    {
        if ($index >= $map['count']) {
            $index = $map['count'] - 1;
        }
        $val = $map['entries']->uint($index * $map['entrySize'], $map['entrySize']);
        if ($val === 0xFFFFFFFF) {
            return [0xFFFF, 0xFFFF];
        }

        return [$val >> $map['innerBits'], $val & ((1 << $map['innerBits']) - 1)];
    }

    /** @param list<int> $coords normalized 16.16 coordinates */
    public function delta(int $outer, int $inner, array $coords): int
    {
        if (($outer === 0xFFFF && $inner === 0xFFFF) || $outer >= count($this->data) || $inner >= $this->data[$outer]['items']) {
            return 0;
        }
        $d = $this->data[$outer];
        $row = $inner * $d['rowSize'];
        $sum = 0;
        for ($m = 0; $m < $d['regions']; $m++) {
            $region = $d['indices']->u16($m * 2);
            $scalar = $this->regionScalar($region, $coords);
            if ($m < $d['words']) {
                $delta = $d['longWords']
                    ? $d['rows']->i32($row + $m * 4)
                    : $d['rows']->i16($row + $m * 2);
            } elseif ($d['longWords']) {
                $delta = $d['rows']->i16($row + $d['words'] * 4 + ($m - $d['words']) * 2);
            } else {
                $delta = $d['rows']->i8($row + $d['words'] * 2 + ($m - $d['words']));
            }
            $sum += $scalar * $delta;
        }

        return ($sum + 0x8000) >> 16;
    }

    /** @param list<int> $coords */
    public function regionScalar(int $region, array $coords): int
    {
        $scalar = 0x10000;
        for ($a = 0; $a < $this->axes; $a++) {
            $record = ($region * $this->axes + $a) * 6;
            $start = $this->regionList->i16($record) * 4;
            $peak = $this->regionList->i16($record + 2) * 4;
            $end = $this->regionList->i16($record + 4) * 4;
            $c = $coords[$a];
            if ($start > $peak || $peak > $end || ($start < 0 && $end > 0 && $peak !== 0) || $peak === 0 || $c === $peak) {
                continue;
            }
            if ($c <= $start || $c >= $end) {
                return 0;
            }
            $scalar = $c < $peak
                ? PHPFontBytes::mulDiv($scalar, $c - $start, $peak - $start)
                : PHPFontBytes::mulDiv($scalar, $end - $c, $end - $peak);
        }

        return $scalar;
    }

    /**
     * CFF2 blend vector (cff_blend_build_vector): multiplies axis factors with mulFix instead of mulDiv.
     *
     * @param list<int>|null $coords
     * @return list<int>
     */
    public function cff2Scalars(int $vsindex, ?array $coords): array
    {
        $d = $this->data[$vsindex];
        $scalars = [];
        for ($m = 0; $m < $d['regions']; $m++) {
            if (is_null($coords)) {
                $scalars[] = 0;
                continue;
            }
            $scalar = 0x10000;
            $region = $d['indices']->u16($m * 2);
            for ($a = 0; $a < $this->axes; $a++) {
                $record = ($region * $this->axes + $a) * 6;
                $start = $this->regionList->i16($record) * 4;
                $peak = $this->regionList->i16($record + 2) * 4;
                $end = $this->regionList->i16($record + 4) * 4;
                $c = $coords[$a];
                if ($start > $peak || $peak > $end || ($start < 0 && $end > 0 && $peak !== 0) || $peak === 0 || $c === $peak) {
                    $factor = 0x10000;
                } elseif ($c < $start || $c > $end) {
                    $factor = 0;
                } elseif ($c < $peak) {
                    $factor = PHPFontBytes::divFix($c - $start, $peak - $start);
                } else {
                    $factor = PHPFontBytes::divFix($end - $c, $end - $peak);
                }
                $scalar = PHPFontBytes::mulFix($scalar, $factor);
            }
            $scalars[] = $scalar;
        }

        return $scalars;
    }
}
