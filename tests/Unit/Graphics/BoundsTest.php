<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\NutsAndBolts\StrokeJoin;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Stroke;

const BLACK = [0.0, 0.0, 0.0];

/** The bounds of a picture that strokes the triangle, (0, 0) to (10, 10), with $stroke. */
function strokedBounds(string $driver, Stroke $stroke): ?array
{
    return recorder($driver)->record(fn (Painter $painter) => $painter->stroke(triangle($painter), new Color(...BLACK), $stroke))->bounds();
}

it('has no bounds when it draws nothing', function (string $driver): void {
    $recorder = recorder($driver);

    expect($recorder->record(fn (Painter $painter) => null)->bounds())->toBeNull()
        ->and($recorder->record(fn (Painter $painter) => $painter->save()->transform(Affine::scaling(2.0, 2.0))->clip(triangle($painter))->restore())->bounds())->toBeNull()
        ->and($recorder->record(fn (Painter $painter) => $painter->fill($painter->path(), new Color(...BLACK)))->bounds())->toBeNull();
})->with('recorders');

it('bounds a fill by its outline, as x, y, width, height', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->fill(triangle($painter, 5.0, 7.0), new Color(...BLACK)));

    expect($picture->bounds())->toBe([5.0, 7.0, 10.0, 10.0]);
})->with('recorders');

it('holds every outline it draws', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter
        ->fill(triangle($painter, 0.0, 0.0), new Color(...BLACK))
        ->fill(triangle($painter, 30.0, 20.0), new Color(...BLACK)));

    expect($picture->bounds())->toBe([0.0, 0.0, 40.0, 30.0]);
})->with('recorders');

it('holds the control points of a curve', function (string $driver): void {
    $curve = recorder($driver)->path()->moveTo(0.0, 0.0)->cubicTo(0.0, 50.0, 20.0, 50.0, 20.0, 0.0);
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->fill($curve, new Color(...BLACK)));

    expect($picture->bounds())->toBe([0.0, 0.0, 20.0, 50.0]);
})->with('recorders');

it('puts an outline through the transforms recorded before it', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter
        ->fill(triangle($painter), new Color(...BLACK))
        ->transform(Affine::translation(100.0, 0.0))
        ->transform(Affine::scaling(2.0, 2.0))
        ->fill(triangle($painter), new Color(...BLACK)));

    expect($picture->bounds())->toBe([0.0, 0.0, 120.0, 20.0]);
})->with('recorders');

it('holds the four corners of a rotated box', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->transform(Affine::rotation(M_PI / 2))->fill(triangle($painter), new Color(...BLACK)));
    [$x, $y, $width, $height] = $picture->bounds();

    expect($x)->toBe(-10.0)
        ->and($y)->toEqualWithDelta(0.0, 1e-9)
        ->and($width)->toEqualWithDelta(10.0, 1e-9)
        ->and($height)->toEqualWithDelta(10.0, 1e-9);
})->with('recorders');

it('forgets a transform at restore', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter
        ->save()
        ->transform(Affine::translation(100.0, 100.0))
        ->fill(triangle($painter), new Color(...BLACK))
        ->restore()
        ->fill(triangle($painter), new Color(...BLACK)));

    expect($picture->bounds())->toBe([0.0, 0.0, 110.0, 110.0]);
})->with('recorders');

it('keeps a transform through a nested save and restore', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter
        ->transform(Affine::translation(50.0, 0.0))
        ->save()
        ->transform(Affine::translation(0.0, 50.0))
        ->restore()
        ->fill(triangle($painter), new Color(...BLACK)));

    expect($picture->bounds())->toBe([50.0, 0.0, 10.0, 10.0]);
})->with('recorders');

it('ignores clips', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter
        ->clip(triangle($painter, 0.0, 0.0))
        ->fill(triangle($painter, 100.0, 100.0), new Color(...BLACK)));

    expect($picture->bounds())->toBe([100.0, 100.0, 10.0, 10.0]);
})->with('recorders');

it('grows a stroke by half its width, and by more where a miter or a square cap reaches further', function (string $driver, Stroke $stroke, float $grown): void {
    expect(strokedBounds($driver, $stroke))->toBe([-$grown, -$grown, 10.0 + 2 * $grown, 10.0 + 2 * $grown]);
})->with('recorders')->with([
    'butt cap, bevel join' => [new Stroke(4.0, StrokeCap::BUTT, StrokeJoin::BEVEL), 2.0],
    'round cap, round join' => [new Stroke(4.0, StrokeCap::ROUND, StrokeJoin::ROUND), 2.0],
    'miter join, limit 4' => [new Stroke(4.0, StrokeCap::BUTT, StrokeJoin::MITER, 4.0), 8.0],
    'miter join, limit 1' => [new Stroke(4.0, StrokeCap::BUTT, StrokeJoin::MITER, 1.0), 2.0],
    'square cap, round join' => [new Stroke(4.0, StrokeCap::SQUARE, StrokeJoin::ROUND), 2.0 * M_SQRT2],
    'square cap, miter limit 1' => [new Stroke(4.0, StrokeCap::SQUARE, StrokeJoin::MITER, 1.0), 2.0 * M_SQRT2],
    'square cap, miter limit 4' => [new Stroke(4.0, StrokeCap::SQUARE, StrokeJoin::MITER, 4.0), 8.0],
    'hairline' => [new Stroke(0.0), 0.0],
]);

it('grows a stroke in its own space, then transforms the box', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter
        ->transform(Affine::scaling(3.0, 3.0))
        ->stroke(triangle($painter), new Color(...BLACK), new Stroke(2.0, StrokeCap::BUTT, StrokeJoin::BEVEL)));

    expect($picture->bounds())->toBe([-3.0, -3.0, 36.0, 36.0]);
})->with('recorders');

it('holds a stroke and a fill together', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter
        ->fill(triangle($painter, 0.0, 0.0), new Color(...BLACK))
        ->stroke(triangle($painter, 20.0, 0.0), new Color(...BLACK), new Stroke(2.0, StrokeCap::BUTT, StrokeJoin::BEVEL)));

    expect($picture->bounds())->toBe([0.0, -1.0, 31.0, 12.0]);
})->with('recorders');

it('says the same on every call', function (string $driver): void {
    $picture = trianglePicture(recorder($driver), 1.0, 2.0);

    expect($picture->bounds())->toBe($picture->bounds())->toBe([1.0, 2.0, 10.0, 10.0]);
})->with('recorders');
