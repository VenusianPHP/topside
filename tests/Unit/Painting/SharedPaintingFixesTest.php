<?php

use Surface\Drawing\PathBuilder;
use Surface\Drawing\PathDasher;
use Surface\Drawing\CommandBuffer;
use Surface\Painting\GradientSpreader;
use Surface\Painting\Testing\MemoryImage;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\PathVerb;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;
use Surface\Contracts\Painting\DashSupport;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

/**
 * The sub-paths of a path as lists of points, rounded to hundredths.
 *
 * @return list<list<array{0: float, 1: float}>>
 */
function dashPieces(Path $path): array
{
    $pieces = [];
    $index = 0;

    foreach ($path->verbs as $verb) {
        if ($verb === PathVerb::MOVE->value) {
            $pieces[] = [[round($path->points[$index], 2), round($path->points[$index + 1], 2)]];
            $index += 2;
        } elseif ($verb === PathVerb::LINE->value) {
            $pieces[count($pieces) - 1][] = [round($path->points[$index], 2), round($path->points[$index + 1], 2)];
            $index += 2;
        }
    }

    return $pieces;
}

function framedPainter(): object
{
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();
    $painter = $bridge->painter('main');
    $painter->prepare(new SurfaceGeometry(100, 80));
    $painter->begin();
    $painter->calls = [];

    return $painter;
}

it('multiplies, inverts and applies matrices', function () {
    $scale = new Matrix(2.0, 0.0, 0.0, 3.0, 0.0, 0.0);
    $move = new Matrix(1.0, 0.0, 0.0, 1.0, 5.0, 7.0);

    expect($scale->multiply($move)->apply(1.0, 1.0))->toBe([12.0, 24.0])
        ->and($move->multiply($scale)->apply(1.0, 1.0))->toBe([7.0, 10.0]);

    $turn = new Matrix(cos(0.5), sin(0.5), -sin(0.5), cos(0.5), 10.0, -4.0);
    [$x, $y] = $turn->inverse()->apply(...$turn->apply(3.0, 8.0));

    expect(round($x, 9))->toBe(3.0)
        ->and(round($y, 9))->toBe(8.0)
        ->and((new Matrix(1.0, 2.0, 2.0, 4.0, 0.0, 0.0))->inverse())->toBeNull()
        ->and($scale->keepsRectsAxisAligned())->toBeTrue()
        ->and((new Matrix(0.0, 1.0, -1.0, 0.0, 0.0, 0.0))->keepsRectsAxisAligned())->toBeTrue()
        ->and($turn->keepsRectsAxisAligned())->toBeFalse();
});

it('cuts a line into dashes along the pattern and its offset', function () {
    $line = (new PathBuilder())->moveTo(0.0, 0.0)->lineTo(30.0, 0.0)->path();

    expect(dashPieces(PathDasher::dash($line, [10.0, 5.0])))->toBe([
        [[0.0, 0.0], [10.0, 0.0]],
        [[15.0, 0.0], [25.0, 0.0]],
    ])->and(dashPieces(PathDasher::dash($line, [10.0, 5.0], 3.0)))->toBe([
        [[0.0, 0.0], [7.0, 0.0]],
        [[12.0, 0.0], [22.0, 0.0]],
        [[27.0, 0.0], [30.0, 0.0]],
    ])->and(dashPieces(PathDasher::dash($line, [10.0, 5.0], -12.0)))->toBe([
        [[0.0, 0.0], [7.0, 0.0]],
        [[12.0, 0.0], [22.0, 0.0]],
        [[27.0, 0.0], [30.0, 0.0]],
    ]);
});

it('repeats an odd dash pattern and leaves a path undashed for a pattern with no length', function () {
    $line = (new PathBuilder())->moveTo(0.0, 0.0)->lineTo(20.0, 0.0)->path();

    expect(dashPieces(PathDasher::dash($line, [3.0])))->toBe([
        [[0.0, 0.0], [3.0, 0.0]],
        [[6.0, 0.0], [9.0, 0.0]],
        [[12.0, 0.0], [15.0, 0.0]],
        [[18.0, 0.0], [20.0, 0.0]],
    ])->and(PathDasher::dash($line, [0.0, 0.0]))->toBe($line)
        ->and(PathDasher::dash($line, [4.0, -1.0]))->toBe($line);
});

it('joins the first and last dash of a closed sub-path and draws zero-length dashes as dots', function () {
    $square = (new PathBuilder())->rect(0.0, 0.0, 10.0, 10.0)->path();
    $line = (new PathBuilder())->moveTo(0.0, 0.0)->lineTo(12.0, 0.0)->path();

    expect(dashPieces(PathDasher::dash($square, [12.0, 4.0])))->toBe([
        [[10.0, 6.0], [10.0, 10.0], [2.0, 10.0]],
        [[0.0, 8.0], [0.0, 0.0], [10.0, 0.0], [10.0, 2.0]],
    ])->and(dashPieces(PathDasher::dash($line, [0.0, 5.0])))->toBe([
        [[0.0, 0.0], [0.0, 0.0]],
        [[5.0, 0.0], [5.0, 0.0]],
        [[10.0, 0.0], [10.0, 0.0]],
    ]);
});

it('keeps a closed sub-path that one dash covers closed', function () {
    $square = PathDasher::dash((new PathBuilder())->rect(0.0, 0.0, 10.0, 10.0)->path(), [50.0, 10.0]);

    expect($square->verbs[count($square->verbs) - 1])->toBe(PathVerb::CLOSE->value);
});

it('flattens a curve within a tenth of a unit before dashing it', function () {
    $circle = (new PathBuilder())->ellipse(0.0, 0.0, 50.0, 50.0)->path();

    foreach (dashPieces(PathDasher::dash($circle, [4.0, 4.0])) as $piece) {
        foreach ($piece as [$x, $y]) {
            expect(abs(hypot($x, $y) - 50.0))->toBeLessThan(0.15);
        }
    }
});

it('lays a repeating linear gradient out over the periods a region reaches', function () {
    $gradient = new LinearGradient(0.0, 0.0, 10.0, 0.0, [
        new ColorStop(0.0, 0xFF << 24 | 0xFF0000),
        new ColorStop(1.0, 0xFF << 24 | 0x0000FF),
    ], Spread::REPEAT);

    expect(GradientSpreader::linearPeriods($gradient, new Rect(-5.0, 0.0, 30.0, 10.0)))->toBe([-1, 3]);

    $padded = GradientSpreader::linear($gradient, -1, 3);

    expect($padded->spread)->toBe(Spread::PAD)
        ->and([$padded->x0, $padded->x1])->toBe([-10.0, 30.0])
        ->and(array_map(fn(ColorStop $s) => [$s->offset, $s->color], $padded->stops))->toBe([
            [0.0, 0xFF << 24 | 0xFF0000], [0.25, 0xFF << 24 | 0x0000FF],
            [0.25, 0xFF << 24 | 0xFF0000], [0.5, 0xFF << 24 | 0x0000FF],
            [0.5, 0xFF << 24 | 0xFF0000], [0.75, 0xFF << 24 | 0x0000FF],
            [0.75, 0xFF << 24 | 0xFF0000], [1.0, 0xFF << 24 | 0x0000FF],
        ]);
});

it('mirrors odd periods of a reflecting gradient and holds the edge colours to each period', function () {
    $stops = GradientSpreader::stops([
        new ColorStop(0.25, 0xFF << 24 | 0xFF0000),
        new ColorStop(0.75, 0xFF << 24 | 0x0000FF),
    ], Spread::REFLECT, 0, 2);

    expect(array_map(fn(ColorStop $s) => [$s->offset, $s->color], $stops))->toBe([
        [0.0, 0xFF << 24 | 0xFF0000], [0.125, 0xFF << 24 | 0xFF0000], [0.375, 0xFF << 24 | 0x0000FF], [0.5, 0xFF << 24 | 0x0000FF],
        [0.5, 0xFF << 24 | 0x0000FF], [0.625, 0xFF << 24 | 0x0000FF], [0.875, 0xFF << 24 | 0xFF0000], [1.0, 0xFF << 24 | 0xFF0000],
    ]);
});

it('lays a repeating radial gradient out along its radius', function () {
    $gradient = new RadialGradient(0.0, 0.0, 10.0, 0.0, 0.0, 0.0, [
        new ColorStop(0.0, 0xFF << 24 | 0xFF0000),
        new ColorStop(1.0, 0xFF << 24 | 0x0000FF),
    ], Spread::REPEAT);

    expect(GradientSpreader::radialPeriods($gradient, new Rect(-30.0, -30.0, 60.0, 60.0)))->toBe([0, 5]);

    $padded = GradientSpreader::radial($gradient, 0, 5);

    expect([$padded->radius, $padded->focal_radius, $padded->spread])->toBe([50.0, 0.0, Spread::PAD])
        ->and(count($padded->stops))->toBe(10);
});

it('clips a turned rectangle as a path unless the painter clips turned rectangles itself', function () {
    $painter = framedPainter();

    $painter->clipRect(10.0, 10.0, 20.0, 20.0);
    $painter->transform(new Matrix(0.0, 1.0, -1.0, 0.0, 50.0, 0.0));
    $painter->clipRect(0.0, 0.0, 10.0, 10.0);
    $painter->transform(new Matrix(cos(0.3), sin(0.3), -sin(0.3), cos(0.3), 0.0, 0.0));
    $painter->clipRect(0.0, 0.0, 10.0, 10.0);
    $painter->clipRect(0.0, 0.0, 10.0, 10.0);

    $ops = array_column($painter->calls, 'op');

    expect($ops)->toBe(['clipRect', 'transform', 'clipRect', 'transform', 'clipPath', 'clipPath'])
        ->and($painter->calls[4]['path'])->toBe($painter->calls[5]['path']);

    $turning = framedPainter();
    $turning->rotated_rect_clips = true;
    $turning->transform(new Matrix(cos(0.3), sin(0.3), -sin(0.3), cos(0.3), 0.0, 0.0));
    $turning->clipRect(0.0, 0.0, 10.0, 10.0);

    expect(array_column($turning->calls, 'op'))->toBe(['transform', 'clipRect']);
});

it('tracks the transform and clip bounds through save, restore, layers and nested buffers', function () {
    $painter = framedPainter();

    $painter->save();
    $painter->transform(new Matrix(2.0, 0.0, 0.0, 2.0, 10.0, 0.0));
    $painter->clipRect(0.0, 0.0, 10.0, 10.0);

    expect($painter->trackedTransform()->apply(1.0, 1.0))->toBe([12.0, 2.0])
        ->and($painter->trackedClipBounds())->toEqual(new Rect(10.0, 0.0, 20.0, 20.0));

    $painter->beginLayer(0.5);
    $painter->clipRect(40.0, 40.0, 5.0, 5.0);

    expect($painter->trackedClipBounds()->width)->toBe(0.0);

    $painter->endLayer();

    expect($painter->trackedClipBounds())->toEqual(new Rect(10.0, 0.0, 20.0, 20.0));

    $painter->restore();

    expect($painter->trackedTransform())->toEqual(Matrix::identity())
        ->and($painter->trackedClipBounds())->toEqual(new Rect(0.0, 0.0, 100.0, 80.0));

    $nested = new CommandBuffer();
    $nested->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 3.0, 3.0));
    $nested->finish();
    $painter->drawBuffer($nested);

    expect($painter->trackedTransform())->toEqual(Matrix::identity());
});

it('narrows the clip bounds to a partial repaint and a clip path', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();
    $painter = $bridge->painter('main');
    $painter->prepare(new SurfaceGeometry(100, 80));
    $painter->begin(new Rect(10.0, 10.0, 20.0, 20.0), new Rect(50.0, 5.0, 10.0, 10.0));

    expect($painter->trackedClipBounds())->toEqual(new Rect(10.0, 5.0, 50.0, 25.0));

    $painter->clipPath((new PathBuilder())->ellipse(20.0, 20.0, 5.0, 5.0)->path());

    expect($painter->trackedClipBounds())->toEqual(new Rect(15.0, 15.0, 10.0, 10.0));
});

it('maps the clip bounds back into a pattern', function () {
    $painter = framedPainter();
    $tile = new MemoryImage(4, 4, PixelFormat::ARGB8888, new PixelMemory(0x3000, 16));
    $pattern = new ImagePattern($tile, new Matrix(1.0, 0.0, 0.0, 1.0, 4.0, 0.0), Spread::REPEAT);

    $painter->transform(new Matrix(0.5, 0.0, 0.0, 0.5, 0.0, 0.0));
    $painter->clipRect(0.0, 0.0, 40.0, 40.0);

    expect($painter->patternBounds($pattern))->toEqual(new Rect(-4.0, 0.0, 40.0, 40.0));

    $painter->clipRect(100.0, 100.0, 4.0, 4.0);

    expect($painter->patternBounds($pattern))->toBeNull();
});

it('hands a painter that cannot spread a gradient a padded one, kept per span of periods', function () {
    $painter = framedPainter();
    $painter->allowed_spreads = [Spread::PAD];
    $gradient = new LinearGradient(0.0, 0.0, 10.0, 0.0, [
        new ColorStop(0.0, 0xFF << 24 | 0xFF0000),
        new ColorStop(1.0, 0xFF << 24 | 0x0000FF),
    ], Spread::REFLECT);

    $painter->fillRect(0.0, 0.0, 100.0, 80.0, $gradient);
    $painter->fillRect(0.0, 0.0, 100.0, 80.0, $gradient);

    $first = $painter->calls[0]['source'];

    expect($first)->toBeInstanceOf(LinearGradient::class)
        ->and($first->spread)->toBe(Spread::PAD)
        ->and([$first->x0, $first->x1])->toBe([0.0, 100.0])
        ->and($painter->calls[1]['source'])->toBe($first);

    $painter->allowed_spreads = [];
    $painter->fillRect(0.0, 0.0, 100.0, 80.0, $gradient);

    expect($painter->calls[2]['source'])->toBe($gradient);
});

it('dashes the path for a painter whose library cannot dash, or cannot shift its dashes', function () {
    $painter = framedPainter();
    $line = (new PathBuilder())->moveTo(0.0, 0.0)->lineTo(30.0, 0.0)->path();
    $dashed = new Stroke(2.0, dashes: [10.0, 5.0]);
    $shifted = new Stroke(2.0, dashes: [10.0, 5.0], dash_offset: 3.0);

    $painter->stroke($line, $shifted, 0xFF << 24);
    expect($painter->calls[0]['stroke'])->toBe($shifted);

    $painter->dash_support = DashSupport::NO_OFFSET;
    $painter->stroke($line, $dashed, 0xFF << 24);
    $painter->stroke($line, $shifted, 0xFF << 24);
    $painter->stroke($line, $shifted, 0xFF << 24);

    expect($painter->calls[1]['stroke'])->toBe($dashed)
        ->and($painter->calls[2]['stroke']->dashes)->toBe([])
        ->and($painter->calls[2]['stroke']->width)->toBe(2.0)
        ->and($painter->calls[3]['stroke'])->toBe($painter->calls[2]['stroke'])
        ->and($painter->calls[3]['path'])->toBe($painter->calls[2]['path']);

    $painter->dash_support = DashSupport::NONE;
    $painter->stroke($line, $dashed, 0xFF << 24);

    expect($painter->calls[4]['stroke']->dashes)->toBe([]);
});

it('records whether a buffer paints its whole clip, through nesting and transport', function () {
    $inner = new CommandBuffer();
    $inner->paint(0xFF << 24 | 0xFF0000);
    $inner->finish();

    $outer = new CommandBuffer();
    $outer->drawBuffer($inner);
    $outer->finish();

    $plain = new CommandBuffer();
    $plain->fillRect(0.0, 0.0, 1.0, 1.0, 0xFF << 24);
    $plain->finish();

    $exported = $outer->export();

    expect($inner->paintsWholeClip())->toBeTrue()
        ->and($outer->paintsWholeClip())->toBeTrue()
        ->and($plain->paintsWholeClip())->toBeFalse()
        ->and(CommandBuffer::fromExport($exported['list'], $exported['table'], 1, true)->paintsWholeClip())->toBeTrue();
});
