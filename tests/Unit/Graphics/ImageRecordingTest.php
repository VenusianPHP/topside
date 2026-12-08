<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\Image;
use Surface\Contracts\NutsAndBolts\ImageSampling;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\FormatSpec;
use Venusian\Topside\Tests\Fakes\Graphics\LogPictureReader;
use Venusian\Topside\Tests\Fakes\Images\FakeImage;

/*
| A recorder keeps the image it is handed, with how it is drawn, and asks it for no pixel. It is bounded by its size, or
| its part's, through the transforms recorded before it.
*/

it('replays an image in order with how it is drawn, and asks it for no pixel', function (string $driver): void {
    $image = new FakeImage();
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter
        ->save()
        ->image($image)
        ->restore()
        ->image($image, 0.5, ImageSampling::NEAREST, [10, 5, 20, 15])
        ->image($image, sampling: ImageSampling::SMOOTH));
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->names())->toBe(['save', 'image', 'restore', 'image', 'image'])
        ->and($reader->log[1][1])->toBeInstanceOf(Image::class)
        ->and(array_slice($reader->log[1], 2))->toBe([1.0, null, null])
        ->and(array_slice($reader->log[3], 2))->toBe([0.5, ImageSampling::NEAREST, [10, 5, 20, 15]])
        ->and(array_slice($reader->log[4], 2))->toBe([1.0, ImageSampling::SMOOTH, null])
        ->and($picture->bounds())->toBe([0.0, 0.0, 30.0, 20.0])
        ->and($image->asked)->toBe([]);
})->with('recorders');

it('hands a reader an image that answers as the author\'s does', function (string $driver): void {
    $format = FormatSpec::bgra8Premultiplied();
    $memory = new PixelMemory(4096, 30, 20, 120, $format, new stdClass());
    $image = new FakeImage(memory: $memory);
    $reader = new LogPictureReader();
    recorder($driver)->record(fn (Painter $painter) => $painter->image($image))->replay($reader);
    $handed = $reader->log[0][1];

    expect($handed->size())->toBe([30, 20])
        ->and($handed->pixels($format))->toBe($memory)
        ->and($handed->part(1, 2, 3, 4, $format))->toBe($memory)
        ->and($image->asked)->toBe([['pixels', $format], ['part', 1, 2, 3, 4, $format]]);
})->with('recorders');

it('records again an image a reader was handed', function (string $driver): void {
    $recorder = recorder($driver);
    $first = new LogPictureReader();
    $second = new LogPictureReader();
    $recorder->record(fn (Painter $painter) => $painter->image(new FakeImage()))->replay($first);
    $recorder->record(fn (Painter $painter) => $painter->image($first->log[0][1]))->replay($second);

    expect($second->log[0][1])->toBe($first->log[0][1]);
})->with('recorders');

it('bounds an image by its size, or its part\'s, through the transforms before it', function (string $driver): void {
    $recorder = recorder($driver);
    $moved = $recorder->record(fn (Painter $painter) => $painter
        ->save()
        ->transform(Affine::translation(100.0, 50.0))
        ->image(new FakeImage())
        ->restore());
    $part = $recorder->record(fn (Painter $painter) => $painter
        ->transform(Affine::scaling(2.0, 3.0))
        ->image(new FakeImage(), part: [20, 10, 4, 3]));
    $joined = $recorder->record(fn (Painter $painter) => $painter
        ->fill(triangle($painter, -5.0, -5.0), new Color(1.0, 0.0, 0.0))
        ->image(new FakeImage()));

    expect($moved->bounds())->toBe([100.0, 50.0, 30.0, 20.0])
        ->and($part->bounds())->toBe([0.0, 0.0, 8.0, 9.0])
        ->and($joined->bounds())->toBe([-5.0, -5.0, 35.0, 25.0]);
})->with('recorders');

it('reports an image\'s box as changed when it is added and when it moves', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group()->add($recorder->record(fn (Painter $painter) => $painter->image(new FakeImage())));
    $list = $recorder->list($root);

    expect($list->changed())->toBe([[0.0, 0.0, 30.0, 20.0]])
        ->and($list->changed())->toBe([]);

    $root->setTransform(Affine::translation(0.0, 40.0));

    expect($list->changed())->toBe([[0.0, 0.0, 30.0, 20.0], [0.0, 40.0, 30.0, 20.0]]);
})->with('recorders');

it('lets an image go with the picture that recorded it', function (string $driver): void {
    $image = new FakeImage();
    $held = WeakReference::create($image);
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->image($image));
    unset($image);

    expect($held->get())->not->toBeNull();

    unset($picture);

    expect($held->get())->toBeNull();
})->with('recorders');

it('refuses an opacity or a part it cannot record, names it, and records nothing', function (string $driver, array $arguments, string $named): void {
    $thrown = null;
    $picture = recorder($driver)->record(function (Painter $painter) use ($arguments, &$thrown): void {
        try {
            $painter->image(new FakeImage(), ...$arguments);
        } catch (GraphicsException $e) {
            $thrown = $e;
        }
    });

    expect($thrown)->toBeInstanceOf(GraphicsException::class)
        ->and($thrown->getMessage())->toContain($named)
        ->and($picture->holdsImages())->toBeFalse()
        ->and($picture->bounds())->toBeNull();
})->with('native recorder')->with([
    'an opacity below 0' => [[-0.5], '-0.5'],
    'an opacity above 1' => [[1.5], '1.5'],
    'an opacity not finite' => [[INF], 'opacity'],
    'a part of three numbers' => [['part' => [0, 0, 5]], 'got 3'],
    'a part that is not whole' => [['part' => [0, 0, 5.5, 5]], 'got float at 2'],
    'an empty part' => [['part' => [0, 0, 0, 5]], '[0, 0, 0, 5]'],
    'a part outside the image' => [['part' => [10, 5, 21, 15]], '[10, 5, 21, 15] is not inside an image of 30 by 20'],
]);

it('takes no image once its picture is recorded', function (string $driver): void {
    $kept = null;
    recorder($driver)->record(function (Painter $painter) use (&$kept): void {
        $kept = $painter;
    });

    expect(fn () => $kept->image(new FakeImage()))->toThrow(GraphicsException::class, 'takes no more calls');
})->with('native recorder');
