<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\PictureReader;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\StrokeStyle;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Venusian\Topside\Tests\Fakes\Graphics\LogPictureReader;
use Venusian\Topside\Tests\Fakes\Typography\FakeTypesetter;

/*
| A picture passes a run over for a reader that is not a GlyphReader, and makes every other call. A picture and a draw
| list say whether they hold a run, from what was recorded, whatever the run's ink.
*/

/** A reader written before runs existed: a PictureReader alone, which writes down the name of each call. */
function plainReader(): PictureReader
{
    return new class implements PictureReader
    {
        /** @var list<string> */
        public array $names = [];

        public function fill(Outline $outline, Paint $paint, FillRule $rule): void
        {
            $this->names[] = 'fill';
        }

        public function stroke(Outline $outline, Paint $paint, StrokeStyle $stroke): void
        {
            $this->names[] = 'stroke';
        }

        public function save(): void
        {
            $this->names[] = 'save';
        }

        public function restore(): void
        {
            $this->names[] = 'restore';
        }

        public function transform(Matrix $matrix): void
        {
            $this->names[] = 'transform';
        }

        public function clip(Outline $outline): void
        {
            $this->names[] = 'clip';
        }
    };
}

/** save, a run, transform, fill, a run, restore. */
function pictureWithRuns(string $driver): \Surface\Contracts\Graphics\Picture
{
    $run = (new FakeTypesetter(ink: [1.0, -9.0, 30.0, 3.0]))->run();

    return recorder($driver)->record(fn (Painter $painter) => $painter
        ->save()
        ->glyphs($run, new Color(0.0, 0.0, 0.0))
        ->transform(Affine::translation(16.0, 24.0))
        ->fill(triangle($painter), new Color(1.0, 0.0, 0.0))
        ->glyphs($run, new Color(0.0, 0.0, 0.0))
        ->restore());
}

it('hands a reader that is not a GlyphReader every call but the runs, and throws nothing', function (string $driver): void {
    $reader = plainReader();

    pictureWithRuns($driver)->replay($reader);

    expect($reader->names)->toBe(['save', 'transform', 'fill', 'restore']);
})->with('recorders');

it('hands a GlyphReader the runs in their places', function (string $driver): void {
    $reader = new LogPictureReader();

    pictureWithRuns($driver)->replay($reader);

    expect($reader->names())->toBe(['save', 'glyphs', 'transform', 'fill', 'glyphs', 'restore']);
})->with('recorders');

it('says whether a picture recorded a run, whatever its ink', function (string $driver): void {
    $recorder = recorder($driver);
    $inkless = $recorder->record(fn (Painter $painter) => $painter->glyphs((new FakeTypesetter())->run(), new Color(0.0, 0.0, 0.0)));

    expect(pictureWithRuns($driver)->holdsGlyphs())->toBeTrue()
        ->and($inkless->holdsGlyphs())->toBeTrue()
        ->and(trianglePicture($recorder)->holdsGlyphs())->toBeFalse()
        ->and($recorder->record(fn (Painter $painter) => $painter->save()->restore())->holdsGlyphs())->toBeFalse();
})->with('recorders');

it('says whether a draw list holds a run anywhere in its tree, and says again after the tree changes', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $inner = $recorder->group();
    $deeper = $recorder->group();
    $root->add($inner->add($deeper))->add(trianglePicture($recorder));
    $list = $recorder->list($root);

    expect($list->runs())->toBeFalse();

    $runs = pictureWithRuns($driver);
    $deeper->add($runs);

    expect($list->runs())->toBeTrue()
        ->and($list->runs())->toBeTrue();

    $deeper->remove($runs);

    expect($list->runs())->toBeFalse()
        ->and($recorder->list($recorder->group())->runs())->toBeFalse();
})->with('recorders');
