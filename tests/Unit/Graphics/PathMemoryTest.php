<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Painter;
use Surface\Graphics\Recorders\PHPDrawListRecorder;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\PathMemory;
use Venusian\Topside\Tests\Fakes\Graphics\LogOutlineReader;

/*
| A path's memory: how many kinds and numbers it has, where they are, and that a kept path's memory stays where it
| was. The segments are read back with ops(), which a driver works out from the same memory. The bytes at the two
| addresses are for native code to read, so an engine's tests check them with its library.
*/

/** @return array{int, int} How many kinds and how many numbers the memory has. */
function counts(PathMemory $memory): array
{
    return [$memory->segments, $memory->count];
}

/** @return array{int, int} Where the kinds and the numbers are. */
function addresses(PathMemory $memory): array
{
    return [$memory->kinds, $memory->numbers];
}

it('has a kind for every segment and every segment\'s numbers', function (string $driver): void {
    $path = recorder($driver)->path()->moveTo(1.0, 2.0)->lineTo(3.0, 4.0)->quadTo(5.0, 6.0, 7.0, 8.0)
        ->cubicTo(9.0, 10.0, 11.0, 12.0, 0.1, -0.0)->close()->lineTo(13.0, 14.0);
    $memory = $path->memory();

    expect(counts($memory))->toBe([7, 18])
        ->and($memory->kinds)->not->toBe(0)
        ->and($memory->numbers)->not->toBe(0)
        ->and($memory->numbers)->not->toBe($memory->kinds)
        ->and($path->ops())->toBe([
            ['M', 1.0, 2.0],
            ['L', 3.0, 4.0],
            ['Q', 5.0, 6.0, 7.0, 8.0],
            ['C', 9.0, 10.0, 11.0, 12.0, 0.1, -0.0],
            ['Z'],
            ['M', 1.0, 2.0],
            ['L', 13.0, 14.0],
        ]);
})->with('recorders');

it('has no address for a path with no segment', function (string $driver): void {
    $memory = recorder($driver)->path()->close()->memory();

    expect([$memory->kinds, $memory->segments, $memory->numbers, $memory->count])->toBe([0, 0, 0, 0]);
})->with('recorders');

it('leaves a kept path\'s memory where it was when the author adds a segment', function (string $driver): void {
    $recorder = recorder($driver);
    $path = $recorder->path()->moveTo(1.0, 1.0)->lineTo(2.0, 2.0);
    $reader = new LogOutlineReader();
    $recorder->record(fn (Painter $painter) => $painter->fill($path, new Color(0.0, 0.0, 0.0)))->replay($reader);
    $kept = $reader->outlines[0]->memory();
    $at = addresses($kept);

    $path->lineTo(3.0, 3.0);

    expect($reader->outlines[0]->memory())->toBe($kept)
        ->and(addresses($kept))->toBe($at)
        ->and(counts($kept))->toBe([2, 4])
        ->and($reader->outlines[0]->ops())->toBe([['M', 1.0, 1.0], ['L', 2.0, 2.0]])
        ->and(counts($path->memory()))->toBe([3, 6])
        ->and($path->ops())->toBe([['M', 1.0, 1.0], ['L', 2.0, 2.0], ['L', 3.0, 3.0]]);
})->with('recorders');

it('keeps each of two paths built by turns whole', function (string $driver): void {
    $recorder = recorder($driver);
    $first = $recorder->path()->moveTo(1.0, 1.0);
    $second = $recorder->path()->moveTo(10.0, 10.0);
    $first->lineTo(2.0, 2.0);
    $second->quadTo(11.0, 11.0, 12.0, 12.0);
    $first->close();
    $second->lineTo(13.0, 13.0);

    expect(counts($first->memory()))->toBe([3, 4])
        ->and(counts($second->memory()))->toBe([3, 8])
        ->and($first->ops())->toBe([['M', 1.0, 1.0], ['L', 2.0, 2.0], ['Z']])
        ->and($second->ops())->toBe([['M', 10.0, 10.0], ['Q', 11.0, 11.0, 12.0, 12.0], ['L', 13.0, 13.0]])
        ->and($first->bounds())->toBe([1.0, 1.0, 2.0, 2.0]);
})->with('recorders');

it('keeps a path whole across full blocks', function (): void {
    // Blocks of 8 kinds and 8 numbers: the path moves when its fifth number pair does not fit, and again as it grows.
    $recorder = new PHPDrawListRecorder(8);
    $earlier = $recorder->path()->moveTo(50.0, 50.0)->lineTo(51.0, 51.0);
    $path = $recorder->path()->moveTo(0.0, 0.0);
    $ops = [['M', 0.0, 0.0]];
    for ($i = 1; $i <= 12; $i++) {
        $path->lineTo((float) $i, (float) $i);
        $ops[] = ['L', (float) $i, (float) $i];
    }
    $path->close();
    $ops[] = ['Z'];

    expect(counts($earlier->memory()))->toBe([2, 4])
        ->and($earlier->ops())->toBe([['M', 50.0, 50.0], ['L', 51.0, 51.0]])
        ->and(counts($path->memory()))->toBe([14, 26])
        ->and($path->ops())->toBe($ops);
});
