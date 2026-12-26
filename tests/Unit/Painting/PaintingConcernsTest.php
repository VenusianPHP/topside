<?php

use Surface\Drawing\PathBuilder;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Venusian\Topside\Tests\Fixtures\Painting\TestPainter;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

it('TracksDrawingState maintains transforms and clips across nested saves, restores, and layers', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestPainter $painter */
    $painter = $bridge->painter('state');
    $geometry = new SurfaceGeometry(200, 100, 2.0);
    $painter->prepare($geometry);

    $clip_path = (new PathBuilder())->rect(0.0, 0.0, 10.0, 10.0)->path();

    $painter->begin();
    expect($painter->currentTransform())->toEqual(new Matrix(2.0, 0.0, 0.0, 2.0, 0.0, 0.0))
        ->and($painter->currentClipBounds($geometry))->toEqual(new Rect(0.0, 0.0, 200.0, 100.0));

    $painter->save();
    $painter->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 10.0, 5.0));
    $painter->clipRect(0.0, 0.0, 40.0, 20.0);

    // Transform: scale 2, translate (20, 10). Clip rect [0..40, 0..20] -> [20..100, 10..50].
    expect($painter->currentTransform())->toEqual(new Matrix(2.0, 0.0, 0.0, 2.0, 20.0, 10.0))
        ->and($painter->currentClipBounds($geometry))->toEqual(new Rect(20.0, 10.0, 80.0, 40.0));

    $painter->beginLayer(0.5, BlendMode::MULTIPLY);
    $painter->clipPath($clip_path, FillRule::EVEN_ODD);
    expect(count($painter->currentClipPaths()))->toBe(1);

    $painter->endLayer();
    // Layer state popped: path clip inside layer is gone, outer save clip & transform remain.
    expect($painter->currentClipPaths())->toBeEmpty()
        ->and($painter->currentClipBounds($geometry))->toEqual(new Rect(20.0, 10.0, 80.0, 40.0));

    $painter->restore();
    // Outer save popped: back to base transform and full target bounds.
    expect($painter->currentTransform())->toEqual(new Matrix(2.0, 0.0, 0.0, 2.0, 0.0, 0.0))
        ->and($painter->currentClipBounds($geometry))->toEqual(new Rect(0.0, 0.0, 200.0, 100.0));

    $painter->end();
});

it('PaintsThroughSecondTarget opens and composites layer and path-clip targets in LIFO order', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestPainter $painter */
    $painter = $bridge->painter('targets');
    $painter->prepare(new SurfaceGeometry(100, 100));

    $clip = (new PathBuilder())->rect(10.0, 10.0, 30.0, 30.0)->path();

    $painter->begin();
    $painter->save();
    $painter->clipRect(10.0, 10.0, 50.0, 50.0);
    $painter->beginLayer(0.5, BlendMode::SCREEN);
    $painter->save();
    $painter->clipPath($clip, FillRule::NON_ZERO);
    $painter->fillRect(10.0, 10.0, 30.0, 30.0, 0xFF << 24 | 0xFF0000);
    $painter->restore();
    $painter->endLayer();
    $painter->restore();
    $painter->end();

    // Target 1: layer (bounds 10,10,50,50, opacity 0.5, SCREEN)
    // Target 2: path clip inside save (composited & closed at inner restore before layer ends)
    $summary = array_map(fn($e) => "{$e['event']}:{$e['id']}", $painter->second_target_events);

    expect($summary)->toBe([
        'open:1',
        'open:2',
        'composite:2',
        'close:2',
        'composite:1',
        'close:1',
    ])->and($painter->second_target_events[0]['bounds'])->toEqual(new Rect(10.0, 10.0, 50.0, 50.0))
        ->and($painter->second_target_events[2]['clip_rule'])->toBe(FillRule::NON_ZERO)
        ->and($painter->second_target_events[4]['opacity'])->toBe(0.5)
        ->and($painter->second_target_events[4]['blend'])->toBe(BlendMode::SCREEN);
});
