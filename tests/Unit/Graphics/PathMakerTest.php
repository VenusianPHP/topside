<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\PathMaker;
use Surface\Graphics\Drivers\C\CPathMaker;
use Surface\Graphics\Drivers\PHP\PHPPathMaker;

/*
| The PathMaker the graphics component binds: a path that belongs to no recording, kept the way the recorder
| graphics.recorder names keeps paths.
*/

it('binds the maker of the recorder graphics.recorder names', function (string $driver, string $class): void {
    if ($driver === 'c' && ! extension_loaded('drawlist')) {
        test()->markTestSkipped('The drawlist extension is not loaded.');
    }
    topside(['graphics' => ['recorder' => $driver]]);

    expect(app(PathMaker::class))->toBeInstanceOf($class)
        ->and(app(PathMaker::class))->toBe(app(PathMaker::class));
})->with([
    'php' => ['php', PHPPathMaker::class],
    'c' => ['c', CPathMaker::class],
]);

it('makes an empty path that no recorder made, whose memory is what is drawn into it', function (string $driver): void {
    if ($driver === 'c' && ! extension_loaded('drawlist')) {
        test()->markTestSkipped('The drawlist extension is not loaded.');
    }
    topside(['graphics' => ['recorder' => $driver]]);
    $path = app(PathMaker::class)->path();

    expect($path->memory()->segments)->toBe(0)
        ->and($path->maker)->toBe(0);

    $memory = $path->moveTo(1.0, 2.0)->lineTo(3.0, 4.0)->close()->memory();

    expect([$memory->segments, $memory->count])->toBe([3, 4])
        ->and([valueAt($memory->kinds, 'uint8_t'), valueAt($memory->kinds + 2, 'uint8_t')])->toBe([77, 90])
        ->and([valueAt($memory->numbers, 'double'), valueAt($memory->numbers + 24, 'double')])->toBe([1.0, 4.0]);
})->with(['php', 'c']);
