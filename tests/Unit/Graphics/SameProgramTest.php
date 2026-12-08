<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GradientSpread;
use Surface\Contracts\NutsAndBolts\ImageSampling;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\NutsAndBolts\StrokeJoin;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\LinearGradient;
use Surface\NutsAndBolts\Stroke;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignGradient;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignMatrix;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignSolid;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignStroke;
use Venusian\Topside\Tests\Fakes\Graphics\ProgramReader;
use Venusian\Topside\Tests\Fakes\Images\FakeImage;
use Venusian\Topside\Tests\Fakes\Typography\BlankFace;
use Venusian\Topside\Tests\Fakes\Typography\FakeTypesetter;

/*
| The same author calls give the same program from every recorder. One list of calls is recorded with the driver
| under test, read by one logging reader, and compared with a log written by hand: no driver's output is what
| another is held to.
*/

it('gives the program written here for these calls', function (string $driver): void {
    $recorder = recorder($driver);
    $own = $recorder->path()->moveTo(0.0, 0.0)->quadTo(5.0, 10.0, 10.0, 0.0)->close();
    $made = $recorder->path()->moveTo(1.0, 2.0)->lineTo(3.0, 4.0)->cubicTo(5.0, 6.0, 7.0, 8.0, 9.0, 1.0);
    $linear = new LinearGradient(0.0, 0.0, 10.0, 0.0, [[0.0, new Color(1.0, 0.0, 0.0)], [1.0, new Color(0.0, 0.0, 1.0, 0.5)]], GradientSpread::REPEAT);

    $first = $recorder->record(fn (Painter $painter) => $painter
        ->save()
        ->transform(Affine::translation(3.0, 4.0))
        ->clip($made)
        ->fill($own, new Color(1.0, 0.5, 0.25), FillRule::EVEN_ODD)
        ->stroke($made, $linear, new Stroke(4.0, StrokeCap::SQUARE, StrokeJoin::ROUND, 4.0, [2.0, 1.0], 0.5))
        ->restore()
        ->fill($made, new Color(0.0, 0.0, 0.0, 0.25)));
    $second = $recorder->record(function (Painter $painter): void {
        $path = $painter->path()->moveTo(20.0, 20.0)->lineTo(30.0, 40.0);
        $painter->transform(new ForeignMatrix([2.0, 0.0, 0.0, 2.0, 1.0, 1.0]))
            ->fill($path, new ForeignSolid())
            ->stroke($path, new ForeignGradient(), new ForeignStroke());
    });

    $inner = $recorder->group()->setOpacity(0.5)->setClip($own)->add($second);
    $root = $recorder->group()->setTransform(Affine::scaling(2.0, 3.0))->add($first)->add($inner);

    // What the author does next reaches no recorded call.
    $own->lineTo(100.0, 100.0);
    $made->lineTo(200.0, 200.0);

    $reader = new ProgramReader();
    $recorder->list($root)->read($reader);

    $ownOps = [['M', 0.0, 0.0], ['Q', 5.0, 10.0, 10.0, 0.0], ['Z']];
    $madeOps = [['M', 1.0, 2.0], ['L', 3.0, 4.0], ['C', 5.0, 6.0, 7.0, 8.0, 9.0, 1.0]];
    $otherOps = [['M', 20.0, 20.0], ['L', 30.0, 40.0]];

    expect($reader->log)->toBe([
        ['enter', [2.0, 0.0, 0.0, 3.0, 0.0, 0.0], null, 1.0],
        ['picture'],
        ['save'],
        ['transform', [1.0, 0.0, 0.0, 1.0, 3.0, 4.0]],
        ['clip', $madeOps, [1.0, 1.0, 9.0, 8.0]],
        ['fill', $ownOps, [0.0, 0.0, 10.0, 10.0], ['solid', [1.0, 0.5, 0.25, 1.0]], 'evenodd'],
        ['stroke', $madeOps, [1.0, 1.0, 9.0, 8.0],
            ['linear', [0.0, 0.0, 10.0, 0.0], [[0.0, 1.0, 0.0, 0.0, 1.0], [1.0, 0.0, 0.0, 1.0, 0.5]], 'repeat'],
            [4.0, 'square', 'round', 4.0, [2.0, 1.0], 0.5, 2.0 * M_SQRT2]],
        ['restore'],
        ['fill', $madeOps, [1.0, 1.0, 9.0, 8.0], ['solid', [0.0, 0.0, 0.0, 0.25]], 'nonzero'],
        ['enter', null, $ownOps, 0.5],
        ['picture'],
        ['transform', [2.0, 0.0, 0.0, 2.0, 1.0, 1.0]],
        ['fill', $otherOps, [20.0, 20.0, 30.0, 40.0], ['solid', [0.25, 0.5, 0.75, 1.0]], 'nonzero'],
        ['stroke', $otherOps, [20.0, 20.0, 30.0, 40.0],
            ['radial', [5.0, 6.0, 7.0], [[0.0, 0.0, 0.0, 0.0, 1.0], [1.0, 1.0, 1.0, 1.0, 0.5]], 'reflect'],
            [6.0, 'round', 'bevel', 4.0, [3.0, 1.0], 2.0, 3.0]],
        ['leave'],
        ['leave'],
    ]);
})->with('recorders');

it('gives the program written here for a glyph run', function (string $driver): void {
    $recorder = recorder($driver);
    $typesetter = new FakeTypesetter(ink: [1.0, -9.0, 30.0, 3.0]);
    $run = $typesetter->run(new BlankFace(new FontSource('/fonts/sans.otf', 1)), 12.0);

    $picture = $recorder->record(fn (Painter $painter) => $painter
        ->save()
        ->transform(Affine::translation(16.0, 24.0))
        ->glyphs($run, new Color(0.0, 0.0, 0.0))
        ->restore()
        ->glyphs($run, new ForeignSolid()));
    $root = $recorder->group()->add($picture);

    $reader = new ProgramReader();
    $recorder->list($root)->read($reader);

    expect($reader->log)->toBe([
        ['enter', null, null, 1.0],
        ['picture'],
        ['save'],
        ['transform', [1.0, 0.0, 0.0, 1.0, 16.0, 24.0]],
        ['glyphs', '/fonts/sans.otf#1', 12.0, 0, [1.0, -9.0, 30.0, 3.0], ['solid', [0.0, 0.0, 0.0, 1.0]]],
        ['restore'],
        ['glyphs', '/fonts/sans.otf#1', 12.0, 0, [1.0, -9.0, 30.0, 3.0], ['solid', [0.25, 0.5, 0.75, 1.0]]],
        ['leave'],
    ])
        ->and($picture->bounds())->toBe([1.0, -9.0, 45.0, 36.0]);
})->with('recorders');

it('gives the program written here for an image', function (string $driver): void {
    $recorder = recorder($driver);
    $image = new FakeImage(30, 20);

    $root = $recorder->group()->add($recorder->record(fn (Painter $painter) => $painter
        ->save()
        ->transform(Affine::translation(16.0, 24.0))
        ->image($image)
        ->restore()
        ->image($image, 0.25, ImageSampling::NEAREST, [1, 2, 3, 4])
        ->image($image, 1.0, ImageSampling::SMOOTH)));

    $reader = new ProgramReader();
    $recorder->list($root)->read($reader);

    expect($reader->log)->toBe([
        ['enter', null, null, 1.0],
        ['picture'],
        ['save'],
        ['transform', [1.0, 0.0, 0.0, 1.0, 16.0, 24.0]],
        ['image', [30, 20], 1.0, null, null],
        ['restore'],
        ['image', [30, 20], 0.25, 'nearest', [1, 2, 3, 4]],
        ['image', [30, 20], 1.0, 'smooth', null],
        ['leave'],
    ]);
})->with('recorders');

it('lets a run go with the picture that recorded it', function (): void {
    $recorder = recorder('c');
    $run = (new FakeTypesetter(ink: [1.0, -9.0, 30.0, 3.0]))->run();
    $held = WeakReference::create($run);

    $picture = $recorder->record(fn (Painter $painter) => $painter->glyphs($run, new Color(0.0, 0.0, 0.0)));
    unset($picture, $run);

    expect($held->get())->toBeNull();
});
