<?php

declare(strict_types=1);

use Surface\Typography\Drivers\PHP\PHPCoverage;

/*
| The code points the php catalog keeps for a face, as ranges: what it says it has, whatever order a font lists them in.
*/

beforeEach(fn () => extension_loaded('ffi') || test()->markTestSkipped('The ffi extension is not loaded.'));

/**
 * The code points from 0 to 60 a coverage of these ranges has.
 *
 * @param list<array{int, int}> $ranges
 * @return list<int>
 */
function covered(array $ranges): array
{
    $coverage = new PHPCoverage();
    foreach ($ranges as [$start, $end]) {
        $coverage->add($start, $end);
    }
    $coverage->settle();

    return array_values(array_filter(range(0, 60), $coverage->has(...)));
}

it('has the code points of its ranges and no other', function (array $ranges, array $has): void {
    expect(covered($ranges))->toBe($has);
})->with([
    'none' => [[], []],
    'one' => [[[3, 5]], [3, 4, 5]],
    'apart' => [[[3, 4], [8, 9]], [3, 4, 8, 9]],
    'touching' => [[[3, 4], [5, 6]], [3, 4, 5, 6]],
    'one inside another' => [[[3, 9], [5, 6]], range(3, 9)],
    'one that starts before the last and reaches it' => [[[5, 9], [3, 6]], range(3, 9)],
    'out of order' => [[[40, 41], [20, 21], [30, 31], [1, 2], [50, 50]], [1, 2, 20, 21, 30, 31, 40, 41, 50]],
    'out of order, the first reaching past the others' => [[[40, 41], [1, 30], [50, 50], [5, 6], [9, 10]], [...range(1, 30), 40, 41, 50]],
    'one that ends before it starts' => [[[9, 3]], []],
]);

it('keeps more ranges than it first has room for, from last to first', function (): void {
    $coverage = new PHPCoverage();
    for ($start = 3000; $start >= 0; $start -= 3) {
        $coverage->add($start, $start);
    }
    $coverage->settle();

    expect(array_map($coverage->has(...), [0, 1, 2, 3, 1500, 1501, 2999, 3000, 3001]))
        ->toBe([true, false, false, true, true, false, false, true, false]);
});

it('holds the largest value a range has', function (): void {
    $coverage = new PHPCoverage();
    $coverage->add(0xFFFFFFFF, 0xFFFFFFFF);
    $coverage->add(0, 0x10FFFF);
    $coverage->settle();

    expect([$coverage->has(0x10FFFF), $coverage->has(0x110000), $coverage->has(0xFFFFFFFF)])->toBe([true, false, true]);
});

it('keeps its ranges packed, eight bytes each', function (): void {
    $before = memory_get_usage();
    $coverage = new PHPCoverage();
    for ($start = 0; $start < 60000; $start += 3) {
        $coverage->add($start, $start);
    }
    $coverage->settle();

    // 20,000 ranges are 160,000 bytes.
    expect(memory_get_usage() - $before)->toBeLessThan(260000);
});
