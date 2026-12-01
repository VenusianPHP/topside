<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\Graphics\DrawList;
use Surface\NutsAndBolts\Path;
use Surface\NutsAndBolts\Color;
use Venusian\Topside\Tests\Fakes\Graphics\LogSceneReader;
use Venusian\Topside\Tests\Fakes\Graphics\ProgramReader;

it('gives an empty path of its own, which builds and reads as a path', function (string $driver): void {
    $recorder = recorder($driver);
    $path = $recorder->path();

    expect($path)->toBeInstanceOf(PathBuilder::class)
        ->and($path->ops())->toBe([])
        ->and($path->bounds())->toBeNull()
        ->and($recorder->path())->not->toBe($path)
        ->and($path->moveTo(1.0, 2.0)->lineTo(3.0, 4.0)->quadTo(5.0, 6.0, 7.0, 8.0)->cubicTo(1.0, 2.0, 3.0, 4.0, 5.0, 6.0)->close())->toBe($path)
        ->and($path->ops())->toBe([['M', 1.0, 2.0], ['L', 3.0, 4.0], ['Q', 5.0, 6.0, 7.0, 8.0], ['C', 1.0, 2.0, 3.0, 4.0, 5.0, 6.0], ['Z']])
        ->and($path->bounds())->toBe([1.0, 2.0, 7.0, 8.0]);
})->with('recorders');

it('gives paths that follow the rules a path has, with the answers a path made with new gives', function (string $driver, Closure $build): void {
    $made = $build(new Path());
    $own = $build(recorder($driver)->path());

    expect($own->ops())->toBe($made->ops())
        ->and($own->bounds())->toBe($made->bounds());
})->with('recorders')->with([
    'a line after a close starts at the closed subpath\'s start' => [fn (Path|PathBuilder $p) => $p->moveTo(1.0, 2.0)->lineTo(3.0, 4.0)->close()->lineTo(5.0, 6.0)],
    'a curve after a close' => [fn (Path|PathBuilder $p) => $p->moveTo(1.0, 2.0)->close()->quadTo(3.0, 3.0, 4.0, 4.0)->close()->cubicTo(1.0, 1.0, 2.0, 2.0, 9.0, 9.0)],
    'a move after a close' => [fn (Path|PathBuilder $p) => $p->moveTo(0.0, 0.0)->close()->moveTo(7.0, 7.0)->lineTo(1.0, 1.0)],
    'a second close' => [fn (Path|PathBuilder $p) => $p->moveTo(0.0, 0.0)->lineTo(1.0, 1.0)->close()->close()],
    'a close with nothing open' => [fn (Path|PathBuilder $p) => $p->close()],
    'a lone move' => [fn (Path|PathBuilder $p) => $p->moveTo(-3.0, -4.0)],
    'numbers no narrower float holds' => [fn (Path|PathBuilder $p) => $p->moveTo(0.1, 1.0e300)->lineTo(1 / 3, -1.0e-300)],
]);

it('gives paths that refuse what a path refuses, in the same words, and keep what they had', function (string $driver, Closure $call, string $words): void {
    foreach ([new Path(), recorder($driver)->path()] as $path) {
        expect(fn () => $call($path))->toThrow(InvalidArgumentException::class, $words)
            ->and($path->ops())->toBe([]);
    }
})->with('native recorder')->with([
    'a line before any move' => [fn (Path|PathBuilder $p) => $p->lineTo(1.0, 1.0), 'A path starts with moveTo().'],
    'a quadratic before any move' => [fn (Path|PathBuilder $p) => $p->quadTo(1.0, 1.0, 2.0, 2.0), 'A path starts with moveTo().'],
    'a cubic before any move' => [fn (Path|PathBuilder $p) => $p->cubicTo(1.0, 1.0, 2.0, 2.0, 3.0, 3.0), 'A path starts with moveTo().'],
    'a number that is not finite' => [fn (Path|PathBuilder $p) => $p->moveTo(INF, 0.0), 'A path takes finite numbers.'],
    'one that is not finite before any move' => [fn (Path|PathBuilder $p) => $p->lineTo(NAN, 0.0), 'A path takes finite numbers.'],
]);

it('keeps one of its paths as it was when recorded', function (string $driver): void {
    $recorder = recorder($driver);
    $path = $recorder->path()->moveTo(0.0, 0.0)->lineTo(10.0, 10.0);
    $ops = $path->ops();
    $picture = $recorder->record(fn (Painter $painter) => $painter->fill($path, new Color(0.0, 0.0, 0.0))->clip($path));
    $path->lineTo(500.0, 500.0);
    $reader = new ProgramReader();
    $picture->replay($reader);

    expect($reader->log[0][1])->toBe($ops)
        ->and($reader->log[1][1])->toBe($ops)
        ->and($picture->bounds())->toBe([0.0, 0.0, 10.0, 10.0]);
})->with('recorders');

it('makes a draw list that walks its tree with the author\'s own nodes', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $picture = trianglePicture($recorder);
    $root->add($picture);
    $list = $recorder->list($root);
    $reader = new LogSceneReader();
    $list->read($reader);

    expect($list)->toBeInstanceOf(DrawList::class)
        ->and($reader->log)->toBe([['enter', $root], ['picture', $picture], ['leave', $root]]);
})->with('recorders');

it('has the revision of its tree, which rises with any change in it', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $inner = $recorder->group();
    $root->add($inner);
    $list = $recorder->list($root);
    $before = $list->revision();

    $list->changed();
    expect($list->revision())->toBe($before)->toBe($root->revision());

    $inner->setOpacity(0.5);
    expect($list->revision())->toBeGreaterThan($before)->toBe($root->revision());
})->with('recorders');

it('keeps its tree as long as it is held', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group()->add(trianglePicture($recorder));
    $list = $recorder->list($root);
    unset($root);

    expect($list->changed())->toBe([[0.0, 0.0, 10.0, 10.0]]);
})->with('recorders');

it('is a final class', function (): void {
    expect((new ReflectionClass(DrawList::class))->isFinal())->toBeTrue();
});
