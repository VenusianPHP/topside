<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Stroke;
use Venusian\Topside\Tests\Fakes\Graphics\ForeignOutline;
use Venusian\Topside\Tests\Fakes\Graphics\LogOutlineReader;
use Venusian\Topside\Tests\Fakes\Graphics\LogPictureReader;

/*
| A path comes from the recorder, and no other outline is taken: not by a painter's fill(), stroke() or clip(), and
| not by a group's setClip().
*/

const FOREIGN_OUTLINE = 'An outline belongs to the recorder that made it; this one did not come from this recorder. Take one from path().';

/** The path of another recorder of the same driver, taken from its painter. */
function pathOfAnotherPainter(string $driver): PathBuilder
{
    $path = null;
    otherRecorder($driver)->record(function (Painter $painter) use (&$path): void {
        $path = triangle($painter);
    });

    return $path;
}

dataset('outlines of others', [
    'a path from another recorder' => [fn (string $driver) => triangle(otherRecorder($driver))],
    'a path from another recorder\'s painter' => [fn (string $driver) => pathOfAnotherPainter($driver)],
    'an Outline of another kind' => [fn (string $driver) => new ForeignOutline([['M', 0.0, 0.0]], [0.0, 0.0, 0.0, 0.0])],
]);

dataset('painter calls that take an outline', [
    'fill' => [fn (Painter $painter, Outline $outline) => $painter->fill($outline, new Color(0.0, 0.0, 0.0))],
    'stroke' => [fn (Painter $painter, Outline $outline) => $painter->stroke($outline, new Color(0.0, 0.0, 0.0), new Stroke())],
    'clip' => [fn (Painter $painter, Outline $outline) => $painter->clip($outline)],
]);

it('refuses in a painter an outline its recorder did not make', function (string $driver, Closure $outline, Closure $call): void {
    $recorder = recorder($driver);
    $other = $outline($driver);

    expect(fn () => $recorder->record(fn (Painter $painter) => $call($painter, $other)))->toThrow(GraphicsException::class, FOREIGN_OUTLINE);
})->with('native recorder')->with('outlines of others')->with('painter calls that take an outline');

it('records nothing for a call it refused', function (string $driver, Closure $call): void {
    $picture = recorder($driver)->record(function (Painter $painter) use ($call): void {
        try {
            $call($painter, new ForeignOutline([['M', 0.0, 0.0]], [0.0, 0.0, 0.0, 0.0]));
        } catch (GraphicsException) {
        }
        $painter->fill(triangle($painter), new Color(0.0, 0.0, 0.0));
    });
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->names())->toBe(['fill']);
})->with('native recorder')->with('painter calls that take an outline');

it('refuses as a group\'s clip an outline its recorder did not make, and keeps the clip it had', function (string $driver, Closure $outline): void {
    $recorder = recorder($driver);
    $group = $recorder->group()->setClip(triangle($recorder));
    $held = $group->clip();
    $before = $group->revision();
    $other = $outline($driver);

    expect(fn () => $group->setClip($other))->toThrow(GraphicsException::class, FOREIGN_OUTLINE)
        ->and($group->clip())->toBe($held)
        ->and($group->revision())->toBe($before);
})->with('recorders')->with('outlines of others');

it('refuses the path of a recorder of the other driver, in the same words', function (string $driver, string $other): void {
    $recorder = recorder($driver);
    $path = triangle(recorder($other));

    expect(fn () => $recorder->record(fn (Painter $painter) => $painter->fill($path, new Color(0.0, 0.0, 0.0))))->toThrow(GraphicsException::class, FOREIGN_OUTLINE)
        ->and(fn () => $recorder->group()->setClip($path))->toThrow(GraphicsException::class, FOREIGN_OUTLINE);
})->with([['c', 'php']]);

it('gives from a painter an empty path of its own, a new one each time', function (string $driver): void {
    recorder($driver)->record(function (Painter $painter): void {
        $path = $painter->path();

        expect($path)->toBeInstanceOf(PathBuilder::class)
            ->and($path->ops())->toBe([])
            ->and($path->bounds())->toBeNull()
            ->and($painter->path())->not->toBe($path);
    });
})->with('recorders');

it('takes a painter\'s path everywhere its recorder takes one', function (string $driver): void {
    $recorder = recorder($driver);
    $kept = null;
    $recorder->record(function (Painter $painter) use (&$kept): void {
        $kept = triangle($painter);
    });
    $picture = $recorder->record(fn (Painter $painter) => $painter->clip($kept)->fill($kept, new Color(0.0, 0.0, 0.0))->stroke($kept, new Color(0.0, 0.0, 0.0), new Stroke()));
    $group = $recorder->group()->setClip($kept)->add($picture);
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->names())->toBe(['clip', 'fill', 'stroke'])
        ->and($group->clip()?->ops())->toBe($kept->ops());
})->with('recorders');

it('takes back an outline it handed a reader, and the clip a group gives', function (string $driver): void {
    $recorder = recorder($driver);
    $reader = new LogOutlineReader();
    $recorder->record(fn (Painter $painter) => $painter->fill(triangle($painter), new Color(0.0, 0.0, 0.0)))->replay($reader);
    $handed = $reader->outlines[0];
    $held = $recorder->group()->setClip(triangle($recorder, 20.0))->clip();

    $picture = $recorder->record(fn (Painter $painter) => $painter->fill($handed, new Color(0.0, 0.0, 0.0))->clip($held));

    expect($picture->bounds())->toBe([0.0, 0.0, 10.0, 10.0])
        ->and($recorder->group()->setClip($handed)->clip()?->ops())->toBe(triangle($recorder)->ops())
        ->and($recorder->group()->setClip($held)->clip()?->ops())->toBe(triangle($recorder, 20.0)->ops())
        ->and(fn () => otherRecorder($driver)->group()->setClip($handed))->toThrow(GraphicsException::class, FOREIGN_OUTLINE);
})->with('recorders');
