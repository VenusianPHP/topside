<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\LinearGradient;
use Surface\NutsAndBolts\Stroke;
use Venusian\Topside\Tests\Fakes\Graphics\LogPictureReader;

it('replays what it recorded, in order, with the values as recorded', function (string $driver): void {
    $path = triangle(recorder($driver));
    $red = new Color(1.0, 0.0, 0.0);
    $blue = new LinearGradient(0.0, 0.0, 10.0, 0.0, [[0.0, new Color(0.0, 0.0, 1.0)], [1.0, new Color(1.0, 1.0, 1.0)]]);
    $stroke = new Stroke(2.0, StrokeCap::ROUND);
    $matrix = Affine::translation(3.0, 4.0);

    $picture = recorder($driver)->record(
        fn (Painter $painter) => $painter->save()->transform($matrix)->clip($path)->fill($path, $red, FillRule::EVEN_ODD)->stroke($path, $blue, $stroke)->restore()
    );
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->names())->toBe(['save', 'transform', 'clip', 'fill', 'stroke', 'restore'])
        ->and($reader->log[1][1]->toArray())->toBe($matrix->toArray())
        ->and($reader->log[2][1])->toBe($path->ops())
        ->and($reader->log[3][1])->toBe($path->ops())
        ->and($reader->log[3][2]->components())->toBe($red->components())
        ->and($reader->log[3][3])->toBe(FillRule::EVEN_ODD)
        ->and([$reader->log[4][2]->kind(), $reader->log[4][2]->geometry(), $reader->log[4][2]->stops(), $reader->log[4][2]->spread()])
        ->toBe([$blue->kind(), $blue->geometry(), $blue->stops(), $blue->spread()])
        ->and([$reader->log[4][3]->width(), $reader->log[4][3]->cap(), $reader->log[4][3]->join(), $reader->log[4][3]->miterLimit(), $reader->log[4][3]->dashes(), $reader->log[4][3]->dashOffset(), $reader->log[4][3]->reach()])
        ->toBe([$stroke->width(), $stroke->cap(), $stroke->join(), $stroke->miterLimit(), $stroke->dashes(), $stroke->dashOffset(), $stroke->reach()]);
})->with('recorders');

it('fills non-zero unless told otherwise', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->fill(triangle($painter), new Color(0.0, 0.0, 0.0)));
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->log[0][3])->toBe(FillRule::NON_ZERO);
})->with('recorders');

it('transforms and flattens nothing when it records', function (string $driver): void {
    $curve = recorder($driver)->path()->moveTo(0.0, 0.0)->cubicTo(5.0, 20.0, 15.0, 20.0, 20.0, 0.0);

    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->transform(Affine::scaling(3.0, 3.0))->fill($curve, new Color(0.0, 0.0, 0.0)));
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->log[1][1])->toBe([['M', 0.0, 0.0], ['C', 5.0, 20.0, 15.0, 20.0, 20.0, 0.0]]);
})->with('recorders');

it('replays the same calls every time', function (string $driver): void {
    $picture = trianglePicture(recorder($driver));
    $first = new LogPictureReader();
    $second = new LogPictureReader();
    $picture->replay($first);
    $picture->replay($second);

    expect($second->log)->toBe($first->log);
})->with('recorders');

it('keeps a path as it was when it was recorded', function (string $driver): void {
    $path = triangle(recorder($driver));
    $ops = $path->ops();
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->fill($path, new Color(0.0, 0.0, 0.0))->stroke($path, new Color(0.0, 0.0, 0.0), new Stroke(0.0))->clip($path));

    $path->lineTo(100.0, 100.0);
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->log[0][1])->toBe($ops)
        ->and($reader->log[1][1])->toBe($ops)
        ->and($reader->log[2][1])->toBe($ops)
        ->and($picture->bounds())->toBe([0.0, 0.0, 10.0, 10.0]);
})->with('recorders');

it('lets a path go on after it is recorded', function (string $driver): void {
    $path = triangle(recorder($driver));
    recorder($driver)->record(fn (Painter $painter) => $painter->fill($path, new Color(0.0, 0.0, 0.0)));

    expect($path->lineTo(100.0, 100.0)->bounds())->toBe([0.0, 0.0, 100.0, 100.0]);
})->with('recorders');

it('records an empty picture', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => null);
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->log)->toBe([])
        ->and($picture->bounds())->toBeNull();
})->with('recorders');

it('hands the author a painter whose calls chain', function (string $driver): void {
    recorder($driver)->record(function (Painter $painter): void {
        expect($painter->save())->toBe($painter)
            ->and($painter->transform(Affine::identity()))->toBe($painter)
            ->and($painter->restore())->toBe($painter);
    });
})->with('recorders');

it('lets a picture that nests save and restore through', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->save()->save()->restore()->restore()->save()->restore());
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->names())->toBe(['save', 'save', 'restore', 'restore', 'save', 'restore']);
})->with('recorders');

it('refuses a picture with more save than restore, when recording ends', function (string $driver): void {
    $recorder = recorder($driver);
    $recorded = 0;

    expect(function () use ($recorder, &$recorded): void {
        $recorder->record(function (Painter $painter) use (&$recorded): void {
            $painter->save()->save()->restore();
            $recorded++;
        });
    })->toThrow(GraphicsException::class, "A picture's save() and restore() calls pair: 2 save(), 1 restore().")
        ->and($recorded)->toBe(1);
})->with('native recorder');

it('refuses a picture with more restore than save', function (string $driver): void {
    $recorder = recorder($driver);

    expect(fn () => $recorder->record(fn (Painter $painter) => $painter->save()->restore()->restore()))
        ->toThrow(GraphicsException::class, "A picture's restore() needs a save() before it in the same picture: 1 save(), 2 restore().");
})->with('native recorder');

it('refuses a restore that comes before its save, though the counts match', function (string $driver): void {
    $recorder = recorder($driver);

    expect(fn () => $recorder->record(fn (Painter $painter) => $painter->restore()->save()))
        ->toThrow(GraphicsException::class, "A picture's restore() needs a save() before it in the same picture: 1 save(), 1 restore().");
})->with('native recorder');

it('takes no more calls from a painter once its picture is recorded', function (string $driver): void {
    $kept = null;
    recorder($driver)->record(function (Painter $painter) use (&$kept): void {
        $kept = $painter;
    });

    $path = triangle(recorder($driver));

    expect(fn () => $kept->fill($path, new Color(0.0, 0.0, 0.0)))->toThrow(GraphicsException::class, 'A picture takes no more calls once it is recorded.');
})->with('native recorder');

it('lets what the author throws through', function (string $driver): void {
    $recorder = recorder($driver);

    expect(fn () => $recorder->record(function (Painter $painter): void {
        $painter->fill(triangle($painter), new Color(0.0, 0.0, 0.0));

        throw new DomainException('stop');
    }))->toThrow(DomainException::class, 'stop');
})->with('recorders');

it('records one picture inside another recording', function (string $driver): void {
    $recorder = recorder($driver);
    $inner = null;
    $outer = $recorder->record(function (Painter $painter) use ($recorder, &$inner): void {
        $painter->save();
        $inner = trianglePicture($recorder);
        $painter->restore();
    });
    $reader = new LogPictureReader();
    $outer->replay($reader);

    expect($reader->names())->toBe(['save', 'restore'])
        ->and($inner->bounds())->toBe([0.0, 0.0, 10.0, 10.0]);
})->with('recorders');
