<?php

use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\BufferStatus;
use Surface\Painting\Testing\SamplePoint;
use Surface\Painting\Testing\PaintingScenes;
use Venusian\Topside\Tests\Fixtures\Painting\TestPainter;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

it('ships shared scenes covering all fifteen drawing commands and valid sample points', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();

    /** @var TestPainter $painter */
    $painter = $bridge->painter('scenes');
    $scenes = PaintingScenes::all();

    $ops_seen = [];

    foreach ($scenes as $scene) {
        expect($scene->buffer->status())->toBe(BufferStatus::FINISHED)
            ->and($scene->points)->not->toBeEmpty();

        $painter->calls = [];
        $painter->prepare(new SurfaceGeometry($scene->width, $scene->height));
        expect($painter->render($scene->buffer))->toBeTrue();

        if (!is_null($scene->second_buffer)) {
            expect($scene->second_buffer->status())->toBe(BufferStatus::FINISHED)
                ->and($painter->render($scene->second_buffer, ...$scene->changed))->toBeTrue();
        }

        foreach ($painter->calls as $call) {
            $ops_seen[$call['op']] = true;
        }
    }

    $expected_ops = [
        'paint',
        'fillRect',
        'fill',
        'stroke',
        'glyphs',
        'drawImage',
        'mask',
        'save',
        'restore',
        'transform',
        'clipRect',
        'clipPath',
        'beginLayer',
        'endLayer',
    ];

    foreach ($expected_ops as $op) {
        expect($ops_seen)->toHaveKey($op);
    }
});

it('matches sample points within premultiplication tolerance and supports blend fallback', function () {
    $point = new SamplePoint(10, 10, 0xFF << 24 | 0x804020, null, 0xFF << 24 | 0x66CC99);

    expect($point->matches(0xFF << 24 | 0x804020))->toBeTrue()
        ->and($point->matches(0xFF << 24 | 0x813F21))->toBeTrue()
        ->and($point->matches(0xFF << 24 | 0x824020))->toBeFalse()
        ->and($point->matches(0xFF << 24 | 0x66CC99, true))->toBeTrue();
});
