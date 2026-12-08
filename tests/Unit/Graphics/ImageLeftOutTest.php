<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\ImageReader;
use Surface\Contracts\Graphics\GlyphReader;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Graphics\PictureReader;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\StrokeStyle;
use Surface\NutsAndBolts\Color;
use Venusian\Topside\Tests\Fakes\Graphics\LogPictureReader;
use Venusian\Topside\Tests\Fakes\Images\FakeImage;
use Venusian\Topside\Tests\Fakes\Typography\FakeTypesetter;

/*
| A picture passes an image over for a reader that is not an ImageReader, and makes every other call, runs to a
| GlyphReader among them. A picture and a draw list say whether they hold an image, from what was recorded.
*/

/** A reader written before images existed: it draws runs, and writes down the name of each call. */
function runReader(): PictureReader&GlyphReader
{
    return new class implements GlyphReader, PictureReader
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

        public function glyphs(GlyphRun $run, Paint $paint): void
        {
            $this->names[] = 'glyphs';
        }
    };
}

/** save, an image, a run, fill, an image, restore. */
function pictureWithImages(string $driver): Picture
{
    return recorder($driver)->record(fn (Painter $painter) => $painter
        ->save()
        ->image(new FakeImage())
        ->glyphs((new FakeTypesetter(ink: [1.0, -9.0, 30.0, 3.0]))->run(), new Color(0.0, 0.0, 0.0))
        ->fill(triangle($painter), new Color(1.0, 0.0, 0.0))
        ->image(new FakeImage(), part: [0, 0, 1, 1])
        ->restore());
}

it('hands a reader that is not an ImageReader every call but the images, and throws nothing', function (string $driver): void {
    $reader = runReader();

    pictureWithImages($driver)->replay($reader);

    expect($reader)->not->toBeInstanceOf(ImageReader::class)
        ->and($reader->names)->toBe(['save', 'glyphs', 'fill', 'restore']);
})->with('recorders');

it('hands an ImageReader the images in their places', function (string $driver): void {
    $reader = new LogPictureReader();

    pictureWithImages($driver)->replay($reader);

    expect($reader->names())->toBe(['save', 'image', 'glyphs', 'fill', 'image', 'restore']);
})->with('recorders');

it('says whether a picture recorded an image, apart from a run', function (string $driver): void {
    $recorder = recorder($driver);
    $image = $recorder->record(fn (Painter $painter) => $painter->image(new FakeImage()));
    $run = $recorder->record(fn (Painter $painter) => $painter->glyphs((new FakeTypesetter())->run(), new Color(0.0, 0.0, 0.0)));

    expect([$image->holdsImages(), $image->holdsGlyphs()])->toBe([true, false])
        ->and([$run->holdsImages(), $run->holdsGlyphs()])->toBe([false, true])
        ->and(trianglePicture($recorder)->holdsImages())->toBeFalse();
})->with('recorders');

it('says whether a draw list holds an image anywhere in its tree, and says again after the tree changes', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $inner = $recorder->group();
    $deeper = $recorder->group();
    $root->add($inner->add($deeper))->add(trianglePicture($recorder));
    $list = $recorder->list($root);

    expect($list->images())->toBeFalse();

    $image = $recorder->record(fn (Painter $painter) => $painter->image(new FakeImage()));
    $deeper->add($image);

    expect($list->images())->toBeTrue()
        ->and($list->images())->toBeTrue()
        ->and($list->runs())->toBeFalse();

    $deeper->remove($image);

    expect($list->images())->toBeFalse();
})->with('recorders');
