<?php

use Surface\Images\ImageBridgeRepository;
use Surface\Images\Testing\ImageFixtures;
use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Venusian\Topside\Tests\Fixtures\Images\TestImageBridge;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

it('decodes a file once, anew after release, and answers null for a missing file', function () {
    $bridge = new TestImageBridge(test()->app);
    $bridge->bringOnline();
    $path = ImageFixtures::path('alpha.png');

    $first = $bridge->image($path);

    expect($first->width())->toBe(32)
        ->and($bridge->image($path))->toBe($first)
        ->and($bridge->image(dirname($path).'/../fixtures/alpha.png'))->toBe($first)
        ->and($bridge->image(dirname($path).'/missing.png'))->toBeNull()
        ->and(test()->app->make('log')->logged('no file there'))->toBeTrue();

    $first->release();

    expect($first->memory()->address)->toBe(0)
        ->and($bridge->image($path))->not->toBe($first);
});

it('stops drawing an image once it is released, though a painter drew it before', function () {
    $images = new TestImageBridge(test()->app);
    $images->bringOnline();
    $painting = new TestPaintingBridge(test()->app);
    $painting->bringOnline();
    $painter = $painting->painter('released');
    $painter->prepare(new SurfaceGeometry(32, 32), PixelFormat::ARGB8888, new PixelMemory(0x9000, 128));
    $image = $images->image(ImageFixtures::path('alpha.png'));

    $frame = function () use ($image): CommandBuffer {
        $buffer = new CommandBuffer();
        $buffer->drawImage($image, new Rect(0, 0, 32, 32), new Rect(0, 0, 32, 32), 1.0, ImageFilter::NEAREST);
        $buffer->finish();

        return $buffer;
    };
    $drawn = fn(): int => count(array_filter($painter->calls, fn(array $call) => $call['op'] === 'drawImage'));

    $painter->render($frame());
    expect($drawn())->toBe(1);

    $image->release();
    $painter->render($frame());
    expect($drawn())->toBe(1);
});

it('resolves named and default bridges through ImageBridgeRepository', function () {
    $bridge = new TestImageBridge(test()->app);
    test()->app->registerInstance('image-bridge:test', $bridge);
    test()->app['config']['images.default'] = 'test';

    $repo = new ImageBridgeRepository(test()->app);

    expect($repo->bridge('test'))->toBe($bridge)
        ->and($repo->bridge())->toBe($bridge)
        ->and($repo->bridge('missing'))->toBeNull();
});
