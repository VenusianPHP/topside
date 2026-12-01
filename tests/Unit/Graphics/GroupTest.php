<?php

declare(strict_types=1);

use Surface\Contracts\Graphics\GraphicsException;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\Recorder;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Color;
use Venusian\Topside\Tests\Fakes\Graphics\LogOutlineReader;
use Venusian\Topside\Tests\Fakes\Graphics\LogPictureReader;
use Venusian\Topside\Tests\Fakes\Graphics\LogSceneReader;
use Venusian\Topside\Tests\Fakes\Graphics\UnsteadyAffine;

it('holds its children in the order they were added', function (string $driver): void {
    $recorder = recorder($driver);
    $group = $recorder->group();
    $first = trianglePicture($recorder);
    $second = $recorder->group();
    $third = trianglePicture($recorder, 5.0);

    expect($group->children())->toBe([])
        ->and($group->add($first)->add($second)->add($third))->toBe($group)
        ->and($group->children())->toBe([$first, $second, $third]);
})->with('recorders');

it('lets a child go, and take it again elsewhere', function (string $driver): void {
    $recorder = recorder($driver);
    $one = $recorder->group();
    $two = $recorder->group();
    $picture = trianglePicture($recorder);
    $other = trianglePicture($recorder, 3.0);
    $one->add($picture)->add($other);

    expect($one->remove($picture))->toBe($one)
        ->and($one->children())->toBe([$other])
        ->and($two->add($picture)->children())->toBe([$picture]);
})->with('recorders');

it('leaves a node alone that it does not hold', function (string $driver): void {
    $recorder = recorder($driver);
    $one = $recorder->group();
    $two = $recorder->group();
    $picture = trianglePicture($recorder);
    $two->add($picture);
    $before = $one->revision();

    $one->remove($picture);

    expect($two->children())->toBe([$picture])
        ->and($one->revision())->toBe($before)
        ->and(fn () => $one->add($picture))->toThrow(GraphicsException::class);
})->with('recorders');

it('refuses a node that already has a parent', function (string $driver): void {
    $recorder = recorder($driver);
    $one = $recorder->group();
    $two = $recorder->group();
    $picture = trianglePicture($recorder);
    $one->add($picture);

    expect(fn () => $two->add($picture))->toThrow(GraphicsException::class, 'A node has one parent; remove it from its group before adding it to another.')
        ->and(fn () => $one->add($picture))->toThrow(GraphicsException::class, 'A node has one parent')
        ->and($two->children())->toBe([]);
})->with('recorders');

it('refuses a group added to a group already under it', function (string $driver): void {
    $recorder = recorder($driver);
    $outer = $recorder->group();
    $middle = $recorder->group();
    $inner = $recorder->group();
    $outer->add($middle);
    $middle->add($inner);

    expect(fn () => $outer->add($outer))->toThrow(GraphicsException::class, 'A group does not go under itself or under a group inside it.')
        ->and(fn () => $inner->add($outer))->toThrow(GraphicsException::class, 'A group does not go under itself or under a group inside it.')
        ->and(fn () => $middle->add($outer))->toThrow(GraphicsException::class, 'A group does not go under itself or under a group inside it.')
        ->and($inner->children())->toBe([]);
})->with('recorders');

it('refuses a node another recorder made', function (string $driver): void {
    $group = recorder($driver)->group();
    $foreign = otherRecorder($driver);

    expect(fn () => $group->add(trianglePicture($foreign)))->toThrow(GraphicsException::class, 'A node belongs to the recorder that made it; this one came from another.')
        ->and(fn () => $group->add($foreign->group()))->toThrow(GraphicsException::class, 'A node belongs to the recorder that made it')
        ->and($group->children())->toBe([]);
})->with('recorders');

it('refuses a root another recorder made, when asked for its draw list', function (string $driver): void {
    $recorder = recorder($driver);
    $foreign = otherRecorder($driver)->group();

    expect(fn () => $recorder->list($foreign))->toThrow(GraphicsException::class, 'A node belongs to the recorder that made it');
})->with('recorders');

it('refuses an opacity outside 0 to 1, or not finite, naming it, when it is set', function (string $driver, float $opacity, string $named): void {
    $group = recorder($driver)->group();
    $before = $group->revision();

    expect(fn () => $group->setOpacity($opacity))->toThrow(GraphicsException::class, "Opacity is a number from 0 to 1, got {$named}.")
        ->and($group->revision())->toBe($before);
})->with('recorders')->with([[-0.1, '-0.1'], [1.5, '1.5'], [NAN, 'NAN'], [INF, 'INF']]);

it('takes an opacity from 0 to 1', function (string $driver): void {
    $group = recorder($driver)->group();

    expect($group->setOpacity(0.0))->toBe($group)
        ->and($group->setOpacity(1.0))->toBe($group)
        ->and($group->setOpacity(0.25))->toBe($group);
})->with('recorders');

it('refuses a transform that is not finite, naming the value, when it is set', function (string $driver): void {
    $group = recorder($driver)->group();
    $before = $group->revision();

    expect(fn () => $group->setTransform(new UnsteadyAffine()))->toThrow(GraphicsException::class, 'A transform takes finite numbers, got INF.')
        ->and($group->revision())->toBe($before);
})->with('recorders');

it('takes a transform and a clip, and lets either go', function (string $driver): void {
    $group = recorder($driver)->group();

    expect($group->setTransform(Affine::scaling(2.0, 2.0))->setClip(triangle(recorder($driver)))->setTransform(null)->setClip(null))->toBe($group);
})->with('recorders');

it('tells a reader that enters a new group it has no transform, no clip and full opacity', function (string $driver): void {
    $group = recorder($driver)->group();
    $reader = new LogSceneReader();
    $group->read($reader);

    expect($reader->settings)->toBe([[$group, null, null, 1.0]]);
})->with('recorders');

it('tells a reader what each group it enters was set to', function (string $driver): void {
    $recorder = recorder($driver);
    $matrix = Affine::translation(3.0, 4.0);
    $clip = triangle($recorder, 1.0, 2.0);
    $root = $recorder->group()->setTransform($matrix)->setClip($clip)->setOpacity(0.25);
    $inner = $recorder->group()->setOpacity(0.5);
    $root->add($inner);

    $reader = new LogSceneReader();
    $root->read($reader);
    [[$first, $transform, $outline, $opacity], [$second, $innerTransform, $innerClip, $innerOpacity]] = $reader->settings;

    expect($first)->toBe($root)
        ->and($transform?->toArray())->toBe($matrix->toArray())
        ->and($outline?->ops())->toBe($clip->ops())
        ->and($outline?->bounds())->toBe($clip->bounds())
        ->and($opacity)->toBe(0.25)
        ->and([$second, $innerTransform, $innerClip, $innerOpacity])->toBe([$inner, null, null, 0.5]);
})->with('recorders');

it('tells a reader a setting that was let go is gone', function (string $driver): void {
    $group = recorder($driver)->group()->setTransform(Affine::scaling(2.0, 2.0))->setClip(triangle(recorder($driver)))->setOpacity(0.5)
        ->setTransform(null)->setClip(null)->setOpacity(1.0);

    expect([$group->transform(), $group->clip(), $group->opacity()])->toBe([null, null, 1.0]);
})->with('recorders');

it('reads a picture by handing it to the scene reader', function (string $driver): void {
    $picture = trianglePicture(recorder($driver));
    $reader = new LogSceneReader();
    $picture->read($reader);

    expect($reader->log)->toBe([['picture', $picture]]);
})->with('recorders');

it('reads a group by entering it, reading its children in order, and leaving it', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $inner = $recorder->group();
    $one = trianglePicture($recorder);
    $two = trianglePicture($recorder, 3.0);
    $three = trianglePicture($recorder, 6.0);
    $root->add($one)->add($inner)->add($three);
    $inner->add($two);

    $reader = new LogSceneReader();
    $root->read($reader);

    expect($reader->log)->toBe([
        ['enter', $root],
        ['picture', $one],
        ['enter', $inner],
        ['picture', $two],
        ['leave', $inner],
        ['picture', $three],
        ['leave', $root],
    ]);
})->with('recorders');

it('reads an empty group as an enter and a leave', function (string $driver): void {
    $group = recorder($driver)->group();
    $reader = new LogSceneReader();
    $group->read($reader);

    expect($reader->log)->toBe([['enter', $group], ['leave', $group]]);
})->with('recorders');

it('raises its revision whenever it changes', function (string $driver, Closure $change): void {
    $recorder = recorder($driver);
    $group = $recorder->group();
    $picture = trianglePicture($recorder);
    $group->add($picture);
    $before = $group->revision();

    $change($group, $picture, $recorder);

    expect($group->revision())->toBeGreaterThan($before);
})->with('recorders')->with([
    'add' => [fn (Group $group, $picture, $recorder) => $group->add(trianglePicture($recorder))],
    'remove' => [fn (Group $group, $picture) => $group->remove($picture)],
    'transform' => [fn (Group $group) => $group->setTransform(Affine::translation(1.0, 1.0))],
    'clip' => [fn (Group $group, $picture, $recorder) => $group->setClip(triangle($recorder))],
    'opacity' => [fn (Group $group) => $group->setOpacity(0.5)],
]);

it('keeps its revision, and the ones above, when a transform has the same components', function (string $driver, ?Affine $first, ?Affine $again): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $group = $recorder->group()->setTransform($first);
    $root->add($group);
    $before = [$root->revision(), $group->revision()];

    expect($group->setTransform($again))->toBe($group)
        ->and([$root->revision(), $group->revision()])->toBe($before);
})->with('recorders')->with([
    'another object, equal components' => [Affine::translation(3.0, 4.0), Affine::translation(3.0, 4.0)],
    'none again' => [null, null],
]);

it('keeps its revision, and the ones above, when a clip has the same segments', function (string $driver, ?Closure $first, ?Closure $again): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $group = $recorder->group()->setClip($first === null ? null : $first($recorder));
    $root->add($group);
    $before = [$root->revision(), $group->revision()];

    expect($group->setClip($again === null ? null : $again($recorder)))->toBe($group)
        ->and([$root->revision(), $group->revision()])->toBe($before);
})->with('recorders')->with([
    'another path, equal segments' => [fn (Recorder $r) => triangle($r), fn (Recorder $r) => triangle($r)],
    'none again' => [null, null],
]);

it('raises its revision when a clip has -0.0 where the one it holds has 0.0', function (string $driver): void {
    $recorder = recorder($driver);
    $group = $recorder->group()->setClip(triangle($recorder, 0.0, 0.0));
    $before = $group->revision();

    expect($group->setClip(triangle($recorder, -0.0, -0.0))->revision())->toBe($before + 1);
})->with('recorders');

it('raises its revision when the path it was clipped by has since grown and is set again', function (string $driver): void {
    $clip = triangle(recorder($driver));
    $group = recorder($driver)->group()->setClip($clip);
    $before = $group->revision();

    $group->setClip($clip->lineTo(50.0, 50.0));

    expect($group->revision())->toBeGreaterThan($before);
})->with('recorders');

it('keeps its revision, and the ones above, when the opacity is the same', function (string $driver, float $opacity): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $group = $recorder->group()->setOpacity($opacity);
    $root->add($group);
    $before = [$root->revision(), $group->revision()];

    expect($group->setOpacity($opacity))->toBe($group)
        ->and([$root->revision(), $group->revision()])->toBe($before);
})->with('recorders')->with(['a new group\'s own' => 1.0, 'one set before' => 0.25]);

it('raises the revision of every group above a change', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $middle = $recorder->group();
    $leaf = $recorder->group();
    $sibling = $recorder->group();
    $root->add($middle)->add($sibling);
    $middle->add($leaf);
    $revisions = fn (): array => [$root->revision(), $middle->revision(), $leaf->revision(), $sibling->revision()];
    $before = $revisions();

    $leaf->setOpacity(0.5);
    $after = $revisions();

    expect($after[0])->toBeGreaterThan($before[0])
        ->and($after[1])->toBeGreaterThan($before[1])
        ->and($after[2])->toBeGreaterThan($before[2])
        ->and($after[3])->toBe($before[3]);
})->with('recorders');

it('raises a group that took a node, and the groups above it, but not the node', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $inner = $recorder->group();
    $root->add($inner);
    $picture = trianglePicture($recorder);
    [$rootBefore, $pictureBefore] = [$root->revision(), $picture->revision()];

    $inner->add($picture);

    expect($root->revision())->toBeGreaterThan($rootBefore)
        ->and($picture->revision())->toBe($pictureBefore);
})->with('recorders');

it('raises the group a node left, and not the group it went to when that is refused', function (string $driver): void {
    $recorder = recorder($driver);
    $one = $recorder->group();
    $two = $recorder->group();
    $picture = trianglePicture($recorder);
    $one->add($picture);
    [$oneBefore, $twoBefore] = [$one->revision(), $two->revision()];

    try {
        $two->add($picture);
    } catch (GraphicsException) {
    }

    expect($two->revision())->toBe($twoBefore)
        ->and($one->revision())->toBe($oneBefore);
})->with('recorders');

it('keeps a picture at one revision, as it never changes', function (string $driver): void {
    $recorder = recorder($driver);
    $picture = trianglePicture($recorder);
    $before = $picture->revision();
    $recorder->group()->add($picture);
    $picture->replay(new LogPictureReader());
    $picture->bounds();

    expect($picture->revision())->toBe($before);
})->with('recorders');

it('keeps its revision when it is only read', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $inner = $recorder->group();
    $picture = trianglePicture($recorder);
    $root->setTransform(Affine::translation(2.0, 2.0))->add($inner);
    $inner->add($picture);
    $before = [$root->revision(), $inner->revision(), $picture->revision()];

    $root->read(new LogSceneReader());
    $root->children();
    $list = $recorder->list($root);
    $list->read(new LogSceneReader());
    $list->changed();
    $list->revision();
    $picture->replay(new LogPictureReader());
    $picture->bounds();

    expect([$root->revision(), $inner->revision(), $picture->revision()])->toBe($before);
})->with('recorders');

it('keeps a clip as it was set', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $clip = triangle($recorder);
    $root->add(trianglePicture($recorder))->setClip($clip);
    $list = $recorder->list($root);
    $list->changed();

    $clip->lineTo(500.0, 500.0);

    expect($list->changed())->toBe([]);
})->with('recorders');

it('keeps a node only its group holds, and gives back that same node', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $root->add($recorder->group()->add(trianglePicture($recorder)));
    $inner = WeakReference::create($root->children()[0]);

    expect($root->children()[0])->toBe($inner->get())
        ->and($root->children()[0]->children()[0])->toBe($inner->get()->children()[0]);
})->with('recorders');

it('lets a tree go at once, with no cycle left for the collector', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group()->setClip(triangle($recorder));
    $inner = $recorder->group();
    $picture = trianglePicture($recorder);
    $root->add($inner);
    $inner->add($picture);
    $list = $recorder->list($root);
    $list->changed();
    $picture->replay(new LogPictureReader());
    $watch = [WeakReference::create($root), WeakReference::create($inner), WeakReference::create($picture), WeakReference::create($root->clip())];

    unset($root, $inner, $picture, $list);

    expect(array_map(static fn (WeakReference $node) => $node->get(), $watch))->toBe([null, null, null, null]);
})->with('recorders');

it('lets a node whose group is gone join another', function (string $driver): void {
    $recorder = recorder($driver);
    $picture = trianglePicture($recorder);
    $child = $recorder->group();
    $recorder->group()->add($picture)->add($child);
    $group = $recorder->group();

    expect($group->add($picture)->add($child)->children())->toBe([$picture, $child]);
})->with('recorders');

it('gives a reader outlines that read as the path did, whatever the path does next', function (string $driver): void {
    $path = recorder($driver)->path()->moveTo(0.1, 0.2)->quadTo(1 / 3, 1.0e300, 5.0, 6.0)->close();
    $ops = $path->ops();
    $box = $path->bounds();
    $picture = recorder($driver)->record(function (Painter $painter) use ($path): void {
        $painter->fill($path, new Color(0.0, 0.0, 0.0));
        $path->lineTo(9.0, 9.0);
        $painter->fill($path, new Color(0.0, 0.0, 0.0));
    });
    $reader = new LogOutlineReader();
    $picture->replay($reader);

    expect($reader->outlines[0]->ops())->toBe($ops)
        ->and($reader->outlines[0]->bounds())->toBe($box)
        ->and($reader->outlines[1]->ops())->toBe($path->ops());
})->with('recorders');

it('takes no call of any kind from a painter once its picture is recorded', function (string $driver, Closure $call): void {
    $kept = null;
    recorder($driver)->record(function (Painter $painter) use (&$kept): void {
        $kept = $painter;
    });

    $path = triangle(recorder($driver));

    expect(fn () => $call($kept, $path))->toThrow(GraphicsException::class, 'A picture takes no more calls once it is recorded.');
})->with('native recorder')->with([
    'fill' => [fn (Painter $painter, PathBuilder $path) => $painter->fill($path, new Color(0.0, 0.0, 0.0))],
    'stroke' => [fn (Painter $painter, PathBuilder $path) => $painter->stroke($path, new Color(0.0, 0.0, 0.0), new Surface\NutsAndBolts\Stroke())],
    'save' => [fn (Painter $painter) => $painter->save()],
    'restore' => [fn (Painter $painter) => $painter->restore()],
    'transform' => [fn (Painter $painter) => $painter->transform(Affine::identity())],
    'clip' => [fn (Painter $painter, PathBuilder $path) => $painter->clip($path)],
    'path' => [fn (Painter $painter) => $painter->path()],
]);

it('hands a reader the same outline on every replay', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter->clip(triangle($painter))->fill(triangle($painter, 5.0), new Color(0.0, 0.0, 0.0)));
    $first = new LogOutlineReader();
    $second = new LogOutlineReader();
    $picture->replay($first);
    $picture->replay($second);

    expect($second->outlines)->toBe($first->outlines)->toHaveCount(2);
})->with('recorders');

it('gives back the clip it holds until a different one is set', function (string $driver): void {
    $recorder = recorder($driver);
    $group = $recorder->group()->setClip(triangle($recorder));
    $held = $group->clip();

    expect($group->setClip(triangle($recorder))->clip())->toBe($held)
        ->and($group->clip())->toBe($group->clip())
        ->and($group->setClip(triangle($recorder, 1.0))->clip()?->ops())->toBe(triangle($recorder, 1.0)->ops());
})->with('recorders');

it('refuses a picture whose transforms multiply past a finite number, when its bounds are asked for', function (string $driver): void {
    $picture = recorder($driver)->record(fn (Painter $painter) => $painter
        ->transform(Affine::scaling(1.0e200, 1.0))
        ->transform(Affine::scaling(1.0e200, 1.0))
        ->fill(triangle($painter), new Color(0.0, 0.0, 0.0)));
    $reader = new LogPictureReader();
    $picture->replay($reader);

    expect($reader->names())->toBe(['transform', 'transform', 'fill'])
        ->and(fn () => $picture->bounds())->toThrow(GraphicsException::class, 'A product of transforms is not finite.');
})->with('recorders');

it('refuses a tree whose transforms multiply past a finite number, and keeps what it saw last', function (string $driver): void {
    $recorder = recorder($driver);
    $root = $recorder->group();
    $inner = $recorder->group();
    $root->add($inner);
    $inner->add(trianglePicture($recorder));
    $list = $recorder->list($root);
    $list->changed();
    $root->setTransform(Affine::scaling(1.0e200, 1.0));
    $inner->setTransform(Affine::scaling(1.0e200, 1.0));

    expect(fn () => $list->changed())->toThrow(GraphicsException::class, 'A product of transforms is not finite.');

    $root->setTransform(null);
    $inner->setTransform(null);

    expect($list->changed())->toBe([]);
})->with('recorders');
