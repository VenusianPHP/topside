<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Painter;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignSolid;
use Venusian\Topside\Tests\Fakes\Graphics\LogPictureReader;
use Venusian\Topside\Tests\Fakes\Typography\FakeTypesetter;

/*
| The php recorder keeps a glyph run as it is handed, with its paint, and bounds it by the run's ink box through the
| transforms recorded before it. The c recorder takes glyphs() with the drawlist extension's glyphs instruction.
*/

it('keeps the run it is handed, and replays it in order with its paint', function (): void {
    $typesetter = new FakeTypesetter();
    $run = $typesetter->run();
    $ink = new Color(0.0, 0.0, 0.0);

    $picture = recorder('php')->record(fn (Painter $painter) => $painter
        ->save()
        ->transform(Affine::translation(16.0, 24.0))
        ->glyphs($run, $ink)
        ->restore());
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->names())->toBe(['save', 'transform', 'glyphs', 'restore'])
        ->and($reader->log[2][1])->toBe($run)
        ->and($reader->log[2][2])->toBe($ink)
        ->and($typesetter->asked)->toBe([]);
});

it('asks a paint no recorder made its questions once, when it is recorded', function (): void {
    $paint = new ForeignSolid();

    $picture = recorder('php')->record(fn (Painter $painter) => $painter->glyphs((new FakeTypesetter())->run(), $paint));
    $picture->replay(new LogPictureReader());
    $picture->replay(new LogPictureReader());

    expect($paint->asked)->toBe(['components' => 1]);
});

it('bounds a run by its ink box through the transforms before it', function (): void {
    $typesetter = new FakeTypesetter(ink: [1.0, -9.0, 30.0, 3.0]);
    $run = $typesetter->run();

    $picture = recorder('php')->record(fn (Painter $painter) => $painter
        ->save()
        ->transform(Affine::translation(16.0, 24.0))
        ->glyphs($run, new Color(0.0, 0.0, 0.0))
        ->restore()
        ->glyphs($run, new Color(0.0, 0.0, 0.0)));

    expect($picture->bounds())->toBe([1.0, -9.0, 45.0, 36.0])
        ->and($picture->bounds())->toBe([1.0, -9.0, 45.0, 36.0])
        ->and($typesetter->asked)->toBe(['ink' => 1]);
});

it('draws nothing to bound when no glyph has ink', function (): void {
    $picture = recorder('php')->record(fn (Painter $painter) => $painter->glyphs((new FakeTypesetter())->run(), new Color(0.0, 0.0, 0.0)));

    expect($picture->bounds())->toBeNull();
});
