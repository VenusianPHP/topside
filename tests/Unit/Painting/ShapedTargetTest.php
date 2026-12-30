<?php

use Surface\Painting\PaintingServiceProvider;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\Shading\DrawState;
use Surface\Contracts\Painting\Shading\TargetShape;
use Surface\Contracts\Painting\Shading\DepthCompare;
use Surface\Contracts\Painting\Shading\TextureFormat;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;

/*
 * A target of a caller's own shape: its size, its colours, its depth and its samples. The painter
 * calls no graphics language: each test reads what the package's hooks were handed, and what was
 * refused. As made, the test painter is a package from before this, whose library makes no such
 * target; a test gives it the limits a library would report.
 */

/**
 * A shader painter prepared offscreen, 100 by 80, with a shader named 'glow', whose library holds a
 * target of 4,096 pixels a side and writes 4 colours in a pass.
 */
function targetPainter(bool $makes_targets = true): TestShaderPainter
{
    test()->app['config']['painting.depth'] = false;
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestShaderPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());
    $painter->prepare(new SurfaceGeometry(100, 80));
    $painter->takes_state = true;
    $painter->target_limits = $makes_targets ? ['side' => 4096, 'colors' => 4] : ['side' => 0, 'colors' => 0];
    $painter->calls = [];

    return $painter;
}

function targetWarnings(): string
{
    return implode("\n", array_column(test()->app->make('log')->warnings, 'message'));
}

it('makes a target of the shape asked for and answers a texture for each colour and its depth', function () {
    $painter = targetPainter();
    $shape = new TargetShape(320, 200, [TextureFormat::RGBA_16_FLOAT, TextureFormat::R_8], depth: true, reads_depth: true, samples: 1);

    $target = $painter->target($shape);
    $made = $painter->hooks('makeShapedTarget');

    expect($made)->toHaveCount(1)
        ->and($made[0]['shape'])->toBe($shape)
        ->and($target->width())->toBe(320)
        ->and($target->height())->toBe(200)
        ->and($target->color()->native)->toEqual((object) ['texture' => 'color', 'of' => $target->native->id, 'index' => 0])
        ->and($target->color(1)->native->index)->toBe(1)
        ->and($target->color(1)->width())->toBe(320)
        ->and($target->depth()->native->texture)->toBe('depth')
        ->and(fn () => $target->color(2))->toThrow(OutOfRangeException::class, 'none at index 2')
        ->and(targetWarnings())->toBe('');
});

it('answers no depth texture for a shape that did not ask to read it', function () {
    $painter = targetPainter();

    expect($painter->target(new TargetShape(64, 64, depth: true))->depth())->toBeNull()
        ->and($painter->target(new TargetShape(64, 64))->depth())->toBeNull();
});

it('refuses each shape its library cannot make, and logs why', function (TargetShape $shape, string $why) {
    $painter = targetPainter();

    expect($painter->target($shape))->toBeNull()
        ->and($painter->hooks('makeShapedTarget'))->toBe([])
        ->and(targetWarnings())->toContain($why);
})->with([
    'no width' => [new TargetShape(0, 40), 'at least one pixel a side, not 0 x 40'],
    'a height below zero' => [new TargetShape(40, -1), 'at least one pixel a side, not 40 x -1'],
    'a side past what the library holds' => [new TargetShape(4097, 8), 'at most 4096 pixels a side, not 4097 x 8'],
    'no colour' => [new TargetShape(8, 8, []), 'at least one colour'],
    'a colour that is no format' => [new TargetShape(8, 8, ['bgra']), 'each colour of a target is a TextureFormat'],
    'more colours than the library writes' => [new TargetShape(8, 8, array_fill(0, 5, TextureFormat::BGRA_8), samples: 1), 'at most 4 colours in one pass, not 5'],
    'samples that are neither 1 nor 4' => [new TargetShape(8, 8, samples: 2), '1 sample or 4, not 2'],
    'two colours with four samples' => [new TargetShape(8, 8, [TextureFormat::BGRA_8, TextureFormat::R_8]), 'more than one colour has one sample'],
    'depth that is read with four samples' => [new TargetShape(8, 8, depth: true, reads_depth: true), 'whose depth is read has one sample'],
    'depth that is read without depth' => [new TargetShape(8, 8, reads_depth: true, samples: 1), 'whose depth is read has depth'],
]);

it('refuses every shape on a package whose library makes no such target, and before it is prepared', function () {
    $old = targetPainter(false);

    expect($old->target(new TargetShape(8, 8)))->toBeNull()
        ->and(targetWarnings())->toContain("its library makes no target of a caller's shape");

    $painter = targetPainter();
    $painter->release();

    expect($painter->target(new TargetShape(8, 8)))->toBeNull()
        ->and(targetWarnings())->toContain('it is not prepared');
});

it('answers null, logged, when the library could not make a shape the base let through', function () {
    $painter = targetPainter();
    $painter->fail_shaped = true;

    expect($painter->target(new TargetShape(8, 8)))->toBeNull()
        ->and($painter->hooks('makeShapedTarget'))->toHaveCount(1)
        ->and(targetWarnings())->toContain('its library could not make it');
});

it('still makes an offscreen as it did: the frame\'s own shape, through the hook it always used', function () {
    $painter = targetPainter();

    $offscreen = $painter->offscreen(50, 40);

    expect($painter->hooks('makeOffscreen'))->toHaveCount(1)
        ->and($painter->hooks('makeShapedTarget'))->toBe([])
        ->and($offscreen->width())->toBe(50)
        ->and($offscreen->height())->toBe(40);
});

it('clears a target as it is entered, and loads what it holds when it is kept', function () {
    $painter = targetPainter();
    $target = $painter->target(new TargetShape(32, 20, samples: 1));

    $painter->begin();
    $painter->into($target, fn () => $painter->draw('glow', null, 4));
    $painter->into($target, fn () => $painter->draw('glow', null, 4), keeps: true);
    $painter->draw('glow', null, 4, 1, '', [0 => $target->color()]);
    $painter->end();

    // The passes after the one the frame began with: the target entered, entered again and kept, then the frame.
    $passes = array_slice($painter->hooks('beginPass'), -3);
    [$first, $second, $shown] = $painter->draws();

    expect($passes[0]['target'])->toBe($target->native)
        ->and($passes[0]['clear'])->toEqual([new Rect(0.0, 0.0, 32.0, 20.0)])
        ->and($passes[1]['target'])->toBe($target->native)
        ->and($passes[1]['clear'])->toBe([])
        ->and($passes[2]['target']->target)->toBe('frame')
        ->and($first->scissor)->toBeNull()
        ->and($second->scissor)->toBeNull()
        ->and($shown->textures[0][0])->toBe($target->color()->native)
        ->and(targetWarnings())->toBe('');
});

it('refuses a draw that reads the target it is drawing into', function () {
    $painter = targetPainter();
    $target = $painter->target(new TargetShape(32, 20, [TextureFormat::BGRA_8, TextureFormat::R_8], samples: 1));

    $painter->begin();
    $painter->into($target, function () use ($painter, $target): void {
        expect($painter->draw('glow', null, 4, 1, '', [1 => $target->color(1)]))->toBeFalse();
    });
    $painter->end();

    expect($painter->draws())->toBe([])
        ->and(targetWarnings())->toContain('the texture at binding 1 belongs to the target being drawn into');
});

it('refuses a draw that tests or writes depth into a target without depth, and takes it into one with', function () {
    $painter = targetPainter();
    $flat = $painter->target(new TargetShape(32, 20, samples: 1));
    $deep = $painter->target(new TargetShape(32, 20, depth: true, samples: 1));
    $tested = new DrawState(DepthCompare::LESS, true);

    $painter->begin();
    $painter->into($flat, function () use ($painter, $tested): void {
        expect($painter->draw('glow', null, 4, state: $tested))->toBeFalse();
    });
    $painter->into($deep, function () use ($painter, $tested): void {
        expect($painter->draw('glow', null, 4, state: $tested))->toBeTrue();
    });
    $painter->end();

    [$draw] = $painter->draws();

    // The application did not ask for depth in the frame: a target of its own with depth takes the draw all the same.
    expect($painter->draws())->toHaveCount(1)
        ->and($draw->depth)->toBe(DepthCompare::LESS)
        ->and($draw->writes_depth)->toBeTrue()
        ->and(targetWarnings())->toContain('the target it draws into has no depth');
});

it('captures nothing while draws go into a target of the caller\'s own', function () {
    $painter = targetPainter();
    $target = $painter->target(new TargetShape(32, 20, samples: 1));
    $captured = 'unasked';

    $painter->begin();
    $painter->into($target, function () use ($painter, &$captured): void {
        $captured = $painter->capture();
    });
    $painter->end();

    expect($captured)->toBeNull()
        ->and($painter->hooks('copyTarget'))->toBe([])
        ->and(targetWarnings())->toContain('a capture is of the frame');
});

it('keeps a target when the painter is prepared again, as for a window moved to another display', function () {
    $painter = targetPainter();
    $target = $painter->target(new TargetShape(32, 20, samples: 1));
    $offscreen = $painter->offscreen(50, 40);

    // Prepared again at another size: the frame's own target is remade, and what was shaped like it goes with it.
    $painter->prepare(new SurfaceGeometry(120, 90));

    expect($painter->hooks('freeShapedTarget'))->toBe([])
        ->and($painter->hooks('freeOffscreen'))->toHaveCount(1);

    $painter->calls = [];
    $painter->begin();

    // The caller's target is entered and read as before; the old offscreen is neither.
    expect($painter->into($target, fn () => $painter->draw('glow', null, 4)))->toBeTrue()
        ->and($painter->draw('glow', null, 4, 1, '', [0 => $target->color()]))->toBeTrue()
        ->and($painter->into($offscreen, fn () => null))->toBeFalse()
        ->and($painter->draw('glow', null, 4, 1, '', [0 => $offscreen]))->toBeFalse();

    $painter->end();

    expect($painter->draws())->toHaveCount(2)
        ->and(targetWarnings())->toContain('it is not an offscreen target it made')
        ->and(targetWarnings())->toContain('the texture at binding 0 is not one it can read');
});

it('frees a target as the painter is released, and then neither enters it nor reads it', function () {
    $painter = targetPainter();
    $target = $painter->target(new TargetShape(32, 20, samples: 1));
    $native = $target->native;

    $painter->release();

    expect(array_column($painter->hooks('freeShapedTarget'), 'target'))->toBe([$native]);

    $painter->prepare(new SurfaceGeometry(100, 80));
    $painter->calls = [];
    $painter->begin();

    expect($painter->into($target, fn () => null))->toBeFalse()
        ->and($painter->draw('glow', null, 4, 1, '', [0 => $target->color()]))->toBeFalse();

    $painter->end();

    expect($painter->draws())->toBe([])
        ->and(targetWarnings())->toContain('it is not one it made, or it was let go')
        ->and(targetWarnings())->toContain('the texture at binding 0 is not one it can read');
});

it('lets a target go once nothing holds it nor a texture of it, and keeps one whose colour is still held', function () {
    $painter = targetPainter();
    $dropped = $painter->target(new TargetShape(32, 32, samples: 1));
    $native = $dropped->native;
    $read = $painter->target(new TargetShape(16, 16, samples: 1))->color();
    unset($dropped);
    $painter->begin();

    expect(array_column($painter->hooks('freeShapedTarget'), 'target'))->toBe([$native])
        ->and($painter->draw('glow', null, 4, textures: [1 => $read]))->toBeTrue();

    $painter->end();
    unset($read);
    $painter->begin();
    $painter->end();

    expect($painter->hooks('freeShapedTarget'))->toHaveCount(2);
});
