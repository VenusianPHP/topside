<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\Recorder;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Stroke;
use Venusian\Topside\Tests\Fakes\Graphics\LogOutlineReader;
use Venusian\Topside\Tests\Fakes\Graphics\LogPictureReader;

/*
| A path a recorder keeps does not change. What a recorded call or a group's clip holds is what a reader and clip()
| are handed, and it takes no segment; the author's own path goes on, and what was recorded stays as it was.
*/

/**
 * Every way a kept path is handed out, from a program whose one path is the triangle with its last side open: the
 * outline, and a closure that gives everything the program holds.
 *
 * @return array{PathBuilder, Closure(): array}
 */
function handedOut(Recorder $recorder, string $from): array
{
    $open = fn (PathBuilder $path): PathBuilder => $path->moveTo(0.0, 0.0)->lineTo(10.0, 0.0)->lineTo(10.0, 10.0);
    $picture = $recorder->record(fn (Painter $painter) => $painter
        ->clip($open($painter->path()))
        ->fill($open($painter->path()), new Color(0.0, 0.0, 0.0))
        ->stroke($open($painter->path()), new Color(0.0, 0.0, 0.0), new Stroke(2.0)));
    $group = $recorder->group()->setClip($open($recorder->path()))->add($picture);
    $reader = new LogOutlineReader();
    $picture->replay($reader);

    $holds = function () use ($picture, $group): array {
        $log = new LogPictureReader();
        $picture->replay($log);
        $outlines = new LogOutlineReader();
        $picture->replay($outlines);

        return [
            $log->names(),
            array_map(fn ($outline) => [$outline->ops(), $outline->bounds()], $outlines->outlines),
            $picture->bounds(),
            $group->clip()?->ops(),
            $group->revision(),
        ];
    };

    return [match ($from) {
        'a group\'s clip' => $group->clip(),
        'a reader of a clip' => $reader->outlines[0],
        'a reader of a fill' => $reader->outlines[1],
        'a reader of a stroke' => $reader->outlines[2],
    }, $holds];
}

dataset('kept paths', ['a group\'s clip', 'a reader of a clip', 'a reader of a fill', 'a reader of a stroke']);

dataset('calls that add to a path', [
    'moveTo' => [fn (PathBuilder $path) => $path->moveTo(90.0, 90.0)],
    'lineTo' => [fn (PathBuilder $path) => $path->lineTo(90.0, 90.0)],
    'quadTo' => [fn (PathBuilder $path) => $path->quadTo(80.0, 80.0, 90.0, 90.0)],
    'cubicTo' => [fn (PathBuilder $path) => $path->cubicTo(70.0, 70.0, 80.0, 80.0, 90.0, 90.0)],
    'close' => [fn (PathBuilder $path) => $path->close()],
]);

it('refuses to add to a path it keeps, and leaves the group and the picture as they were', function (string $driver, string $from, Closure $call): void {
    [$kept, $holds] = handedOut(recorder($driver), $from);
    $ops = $kept->ops();
    $before = $holds();

    expect(fn () => $call($kept))->toThrow(GraphicsException::class, 'A recorded path does not change.')
        ->and($kept->ops())->toBe($ops)
        ->and($holds())->toBe($before);
})->with('native recorder')->with('kept paths')->with('calls that add to a path');

it('says a kept path does not change before it looks at the numbers', function (string $driver): void {
    [$kept] = handedOut(recorder($driver), 'a group\'s clip');

    expect(fn () => $kept->moveTo(INF, NAN))->toThrow(GraphicsException::class, 'A recorded path does not change.')
        ->and(fn () => $kept->lineTo(INF, 0.0))->toThrow(GraphicsException::class, 'A recorded path does not change.');
})->with('native recorder');

it('refuses to add to a kept path that had no point, or was closed', function (string $driver): void {
    $recorder = recorder($driver);
    $empty = $recorder->group()->setClip($recorder->path())->clip();
    $closed = $recorder->group()->setClip(triangle($recorder))->clip();

    expect(fn () => $empty->close())->toThrow(GraphicsException::class, 'A recorded path does not change.')
        ->and(fn () => $empty->lineTo(1.0, 1.0))->toThrow(GraphicsException::class, 'A recorded path does not change.')
        ->and(fn () => $closed->close())->toThrow(GraphicsException::class, 'A recorded path does not change.')
        ->and($empty->ops())->toBe([])
        ->and($closed->ops())->toBe(triangle($recorder)->ops());
})->with('native recorder');

it('lets the author add to the path they passed in, and what was recorded stays', function (string $driver): void {
    $recorder = recorder($driver);
    $path = $recorder->path()->moveTo(0.0, 0.0)->lineTo(10.0, 10.0);
    $ops = $path->ops();
    $picture = $recorder->record(fn (Painter $painter) => $painter->clip($path)->fill($path, new Color(0.0, 0.0, 0.0))->stroke($path, new Color(0.0, 0.0, 0.0), new Stroke(0.0)));
    $group = $recorder->group()->setClip($path);
    $revision = $group->revision();

    $path->lineTo(50.0, 50.0)->quadTo(60.0, 60.0, 70.0, 70.0)->cubicTo(1.0, 1.0, 2.0, 2.0, 3.0, 3.0)->close()->moveTo(5.0, 5.0);
    $reader = new LogOutlineReader();
    $picture->replay($reader);

    expect($path->ops())->toHaveCount(7)
        ->and(array_map(fn ($outline) => $outline->ops(), $reader->outlines))->toBe([$ops, $ops, $ops])
        ->and($group->clip()?->ops())->toBe($ops)
        ->and($group->revision())->toBe($revision)
        ->and($picture->bounds())->toBe([0.0, 0.0, 10.0, 10.0]);
})->with('recorders');

it('keeps a kept path as it is when it is recorded again or set as another clip', function (string $driver): void {
    $recorder = recorder($driver);
    $held = $recorder->group()->setClip(triangle($recorder))->clip();
    $reader = new LogOutlineReader();
    $recorder->record(fn (Painter $painter) => $painter->fill($held, new Color(0.0, 0.0, 0.0)))->replay($reader);

    expect($reader->outlines[0])->toBe($held)
        ->and($recorder->group()->setClip($held)->clip())->toBe($held)
        ->and(fn () => $held->lineTo(1.0, 1.0))->toThrow(GraphicsException::class, 'A recorded path does not change.');
})->with('native recorder');
