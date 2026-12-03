<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Recorder;
use Surface\Contracts\NutsAndBolts\PathBuilder;

/*
| The rectangle a path is. Every expected value is worked by hand.
*/

/** A path from $recorder built a call at a time, one call for each segment of the list. */
function pathOf(Recorder $recorder, array $segments): PathBuilder
{
    $path = $recorder->path();
    foreach ($segments as $numbers) {
        $kind = array_shift($numbers);
        $path->{['M' => 'moveTo', 'L' => 'lineTo', 'Q' => 'quadTo', 'C' => 'cubicTo', 'Z' => 'close'][$kind]}(...$numbers);
    }

    return $path;
}

dataset('rectangles', [
    'clockwise, three lines' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 2.0, 8.0]]],
    'clockwise, three lines and a close' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 2.0, 8.0], ['Z']]],
    'clockwise, four lines' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 2.0, 8.0], ['L', 2.0, 3.0]]],
    'clockwise, four lines and a close' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 2.0, 8.0], ['L', 2.0, 3.0], ['Z']]],
    'counterclockwise, three lines' => [[['M', 2.0, 3.0], ['L', 2.0, 8.0], ['L', 12.0, 8.0], ['L', 12.0, 3.0]]],
    'counterclockwise, three lines and a close' => [[['M', 2.0, 3.0], ['L', 2.0, 8.0], ['L', 12.0, 8.0], ['L', 12.0, 3.0], ['Z']]],
    'counterclockwise, four lines' => [[['M', 2.0, 3.0], ['L', 2.0, 8.0], ['L', 12.0, 8.0], ['L', 12.0, 3.0], ['L', 2.0, 3.0]]],
    'counterclockwise from the far corner, four lines and a close' => [[['M', 12.0, 8.0], ['L', 12.0, 3.0], ['L', 2.0, 3.0], ['L', 2.0, 8.0], ['L', 12.0, 8.0], ['Z']]],
]);

dataset('other paths', [
    'no segment' => [[]],
    'a diamond in the same box' => [[['M', 7.0, 3.0], ['L', 12.0, 5.5], ['L', 7.0, 8.0], ['L', 2.0, 5.5], ['Z']]],
    'two lines' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['Z']]],
    'a fourth line that does not return' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 2.0, 8.0], ['L', 2.0, 4.0]]],
    'five lines' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 2.0, 8.0], ['L', 2.0, 3.0], ['L', 12.0, 3.0]]],
    'a curve for a side' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['Q', 7.0, 8.0, 2.0, 8.0], ['Z']]],
    'a cubic after the rectangle' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 2.0, 8.0], ['C', 2.0, 7.0, 2.0, 4.0, 2.0, 3.0]]],
    'a second subpath' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 2.0, 8.0], ['Z'], ['M', 20.0, 20.0]]],
    'a side along the one before it' => [[['M', 2.0, 3.0], ['L', 7.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['Z']]],
    'a side without length' => [[['M', 2.0, 3.0], ['L', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['Z']]],
    'a fourth corner off the upright' => [[['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 3.0, 8.0], ['Z']]],
]);

it('answers the rectangle of one closed axis-aligned rectangle, in either winding', function (string $driver, array $segments): void {
    expect(pathOf(recorder($driver), $segments)->rect())->toBe([2.0, 3.0, 12.0, 8.0]);
})->with('recorders')->with('rectangles');

it('answers no rectangle for any other path', function (string $driver, array $segments): void {
    expect(pathOf(recorder($driver), $segments)->rect())->toBeNull();
})->with('recorders')->with('other paths');

it('answers for its own segments when other paths were built before and after it', function (string $driver): void {
    $recorder = recorder($driver);
    $before = pathOf($recorder, [['M', 100.0, 100.0], ['L', 101.0, 102.0]]);
    $path = pathOf($recorder, [['M', 2.0, 3.0], ['L', 12.0, 3.0], ['L', 12.0, 8.0], ['L', 2.0, 8.0]]);
    $after = pathOf($recorder, [['M', 50.0, 60.0], ['L', 70.0, 60.0], ['L', 70.0, 90.0], ['L', 50.0, 90.0], ['Z']]);

    expect($path->rect())->toBe([2.0, 3.0, 12.0, 8.0])
        ->and($after->rect())->toBe([50.0, 60.0, 70.0, 90.0])
        ->and($before->rect())->toBeNull();

    $path->lineTo(2.0, 4.0);

    expect($path->rect())->toBeNull();
})->with('recorders');
