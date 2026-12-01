<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Painter;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;

/** Three pictures, each a triangle 10 across, at x = 0, 20 and 40, under one group. */
function threeUnder(string $driver): array
{
    $recorder = recorder($driver);
    $root = $recorder->group();
    $pictures = [trianglePicture($recorder, 0.0), trianglePicture($recorder, 20.0), trianglePicture($recorder, 40.0)];
    foreach ($pictures as $picture) {
        $root->add($picture);
    }

    return [$recorder, $root, $pictures, $recorder->list($root)];
}

it('reports everything the first time it is asked', function (string $driver): void {
    [0 => $recorder, 1 => $root, 3 => $list] = threeUnder($driver);

    expect($list->changed())->toBe([[0.0, 0.0, 10.0, 10.0], [20.0, 0.0, 10.0, 10.0], [40.0, 0.0, 10.0, 10.0]]);
})->with('recorders');

it('reports nothing for an empty tree', function (string $driver): void {
    $recorder = recorder($driver);

    expect($recorder->list($recorder->group())->changed())->toBe([]);
})->with('recorders');

it('reports nothing when nothing differs', function (string $driver): void {
    [0 => $recorder, 1 => $root, 3 => $list] = threeUnder($driver);
    $list->changed();

    expect($list->changed())->toBe([])
        ->and($list->changed())->toBe([]);
})->with('recorders');

it('reports a picture that was added', function (string $driver): void {
    [0 => $recorder, 1 => $root, 3 => $list] = threeUnder($driver);
    $list->changed();

    $root->add(trianglePicture($recorder, 60.0));

    expect($list->changed())->toBe([[60.0, 0.0, 10.0, 10.0]]);
})->with('recorders');

it('reports the box of a picture that was removed', function (string $driver): void {
    [$recorder, $root, $pictures, $list] = threeUnder($driver);
    $list->changed();

    $root->remove($pictures[1]);

    expect($list->changed())->toBe([[20.0, 0.0, 10.0, 10.0]])
        ->and($list->changed())->toBe([]);
})->with('recorders');

it('reports the old and the new box of a picture that was replaced', function (string $driver): void {
    [$recorder, $root, $pictures, $list] = threeUnder($driver);
    $list->changed();

    $root->remove($pictures[1])->add(trianglePicture($recorder, 25.0));

    expect($list->changed())->toEqualCanonicalizing([[20.0, 0.0, 10.0, 10.0], [25.0, 0.0, 10.0, 10.0]]);
})->with('recorders');

it('reports the old and the new box of every picture under a group that moved', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $moving = $recorder->group();
    $still = trianglePicture($recorder, 100.0);
    $root->add($moving)->add($still);
    $moving->add(trianglePicture($recorder, 0.0))->add(trianglePicture($recorder, 20.0));
    $list = $recorder->list($root);
    $list->changed();

    $moving->setTransform(Affine::translation(0.0, 50.0));

    expect($list->changed())->toBe([
        [0.0, 0.0, 10.0, 10.0], [0.0, 50.0, 10.0, 10.0],
        [20.0, 0.0, 10.0, 10.0], [20.0, 50.0, 10.0, 10.0],
    ]);
})->with('recorders');

it('reports a move of the root itself', function (string $driver): void {
    [0 => $recorder, 1 => $root, 3 => $list] = threeUnder($driver);
    $list->changed();

    $root->setTransform(Affine::translation(5.0, 5.0));

    expect($list->changed())->toBe([
        [0.0, 0.0, 10.0, 10.0], [5.0, 5.0, 10.0, 10.0],
        [20.0, 0.0, 10.0, 10.0], [25.0, 5.0, 10.0, 10.0],
        [40.0, 0.0, 10.0, 10.0], [45.0, 5.0, 10.0, 10.0],
    ]);
})->with('recorders');

it('puts a box through every transform above it', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group()->setTransform(Affine::translation(100.0, 0.0));
    $inner = $recorder->group()->setTransform(Affine::scaling(2.0, 2.0));
    $root->add($inner);
    $inner->add(trianglePicture($recorder, 5.0));

    $list = $recorder->list($root);
    expect($list->changed())->toBe([[110.0, 0.0, 20.0, 20.0]]);
})->with('recorders');

it('reports a picture once when only what applies to it changed', function (string $driver): void {
    [0 => $recorder, 1 => $root, 3 => $list] = threeUnder($driver);
    $list->changed();

    $root->setOpacity(0.5);

    expect($list->changed())->toBe([[0.0, 0.0, 10.0, 10.0], [20.0, 0.0, 10.0, 10.0], [40.0, 0.0, 10.0, 10.0]]);
})->with('recorders');

it('reports a picture whose clip changed', function (string $driver): void {
    [0 => $recorder, 1 => $root, 3 => $list] = threeUnder($driver);
    $list->changed();

    $root->setClip(triangle($recorder));

    expect($list->changed())->toHaveCount(3);

    $root->setClip(triangle($recorder));

    expect($list->changed())->toBe([]);
})->with('recorders');

it('reports a picture that left its place in the paint order, and no other', function (string $driver): void {
    [$recorder, $root, $pictures, $list] = threeUnder($driver);
    $list->changed();

    $root->remove($pictures[0])->add($pictures[0]);

    expect($list->changed())->toBe([[0.0, 0.0, 10.0, 10.0]]);
})->with('recorders');

it('reports a picture that moved to another group in the same tree', function (string $driver): void {
    [$recorder, $root, $pictures, $list] = threeUnder($driver);
    $other = $recorder->group()->setTransform(Affine::translation(0.0, 30.0));
    $root->add($other);
    $list->changed();

    $root->remove($pictures[2]);
    $other->add($pictures[2]);

    expect($list->changed())->toBe([[40.0, 0.0, 10.0, 10.0], [40.0, 30.0, 10.0, 10.0]]);
})->with('recorders');

it('skips a picture that draws nothing', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $root->add($recorder->record(fn (Painter $painter) => $painter->save()->restore()));

    $list = $recorder->list($root);
    expect($list->changed())->toBe([]);
})->with('recorders');

it('holds a stroked picture by its grown box', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $root->add($recorder->record(fn (Painter $painter) => $painter->stroke(triangle($painter), new Color(0.0, 0.0, 0.0), new Surface\NutsAndBolts\Stroke(2.0, join: Surface\Contracts\NutsAndBolts\StrokeJoin::BEVEL))));

    $list = $recorder->list($root);
    expect($list->changed())->toBe([[-1.0, -1.0, 12.0, 12.0]]);
})->with('recorders');

it('keeps what each draw list saw apart', function (string $driver): void {
    $recorder = recorder($driver);
    $one = $recorder->group()->add(trianglePicture($recorder, 0.0));
    $two = $recorder->group()->add(trianglePicture($recorder, 50.0));
    $first = $recorder->list($one);
    $second = $recorder->list($two);
    $again = $recorder->list($one);

    expect($first->changed())->toBe([[0.0, 0.0, 10.0, 10.0]])
        ->and($second->changed())->toBe([[50.0, 0.0, 10.0, 10.0]])
        ->and($first->changed())->toBe([])
        ->and($second->changed())->toBe([])
        ->and($again->changed())->toBe([[0.0, 0.0, 10.0, 10.0]]);

    $one->add(trianglePicture($recorder, 70.0));

    expect($second->changed())->toBe([])
        ->and($first->changed())->toBe([[70.0, 0.0, 10.0, 10.0]]);
})->with('recorders');

it('asks about the subtree it is made of, and nothing above it', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $part = $recorder->group();
    $root->add($part)->add(trianglePicture($recorder, 90.0));
    $part->add(trianglePicture($recorder, 0.0));

    expect($recorder->list($part)->changed())->toBe([[0.0, 0.0, 10.0, 10.0]]);
})->with('recorders');
