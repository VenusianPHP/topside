<?php

use Surface\Drawing\PathBuilder;
use Surface\Drawing\CommandDump;
use Surface\Drawing\CommandBuffer;
use Surface\Painting\Routing\RoutedImage;
use Surface\Painting\Testing\MemoryImage;
use Surface\Painting\Testing\SceneImages;
use Surface\Painting\Testing\PaintingScenes;
use Surface\Painting\Testing\OutlineGlyphRun;
use Surface\Painting\Routing\RoutedGlyphRun;
use Surface\Painting\Routing\RoutedParagraph;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\FontSource;
use Venusian\Topside\Tests\Fixtures\Fonts\TestSetLine;
use Venusian\Topside\Tests\Fixtures\Fonts\TestSetParagraph;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Painting\Routing\PaintingRouter;
use Surface\Painting\Routing\CommandBufferPacker;
use Surface\Painting\Routing\PaintingRouteSelector;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;

it('packs and unpacks CommandBuffers while sending each object only once', function () {
    $path = (new PathBuilder())->rect(0.0, 0.0, 20.0, 20.0)->path();
    $stroke = new Stroke(4.0);
    $gradient = new LinearGradient(0.0, 0.0, 20.0, 0.0, [
        new ColorStop(0.0, 0xFF << 24 | 0xFF0000),
        new ColorStop(1.0, 0xFF << 24 | 0x0000FF),
    ]);

    $child = new CommandBuffer();
    $child->fill($path, $gradient);
    $child->finish();

    $parent = new CommandBuffer();
    $parent->stroke($path, $stroke, 0xFF << 24 | 0x00FF00);
    $parent->drawBuffer($child);
    $parent->finish();

    $sender = new CommandBufferPacker();
    $receiver = new CommandBufferPacker();

    $first = $sender->pack($parent);
    expect($first['defs'])->not->toBeEmpty();

    $unpacked_first = $receiver->unpack($first);
    expect($unpacked_first->equals($parent))->toBeTrue();

    // Packing the exact same buffer a second time sends zero new definitions
    $second = $sender->pack($parent);
    expect($second['defs'])->toBeEmpty();

    $unpacked_second = $receiver->unpack($second);
    expect($unpacked_second)->toBe($unpacked_first);
});

it('routes painters inline, manages bridge online/offline lifecycle, and answers PaintingFrameResult', function () {
    $bridge = new TestPaintingBridge(test()->app);
    $loop = testLoop();
    $router = new PaintingRouter(test()->app, $loop, testAutoload());

    expect($bridge->online())->toBeFalse();

    $routed = $router->painter('main', $bridge, PaintingRoute::INLINE);
    expect($routed->route())->toBe(PaintingRoute::INLINE)
        ->and($bridge->online())->toBeTrue()
        ->and($routed->prepare(new SurfaceGeometry(100, 80)))->toBeTrue()
        ->and($routed->memory())->not->toBeNull();

    $buffer = new CommandBuffer();
    $buffer->paint(0xFF << 24 | 0xFF0000);
    $buffer->finish();

    $result = $loop->await($routed->submit($buffer));
    expect($result->ok)->toBeTrue()
        ->and($result->repainted)->toEqual([new Rect(0.0, 0.0, 100.0, 80.0)])
        ->and($result->memory)->not->toBeNull();

    // Same buffer again paints nothing
    $repeat = $loop->await($routed->submit($buffer));
    expect($repeat->ok)->toBeTrue()
        ->and($repeat->repainted)->toBe([]);

    // Releasing the last painter takes the bridge offline
    $routed->release();
    expect($bridge->online())->toBeFalse();

    $router->shutdown();
});

it('selects routes respecting explicit override and leavesMainThread()', function () {
    $bridge = new TestPaintingBridge(test()->app);

    expect(PaintingRouteSelector::select($bridge, PaintingRoute::INLINE))->toBe(PaintingRoute::INLINE)
        ->and(PaintingRouteSelector::select($bridge, PaintingRoute::PROCESS))->toBe(PaintingRoute::PROCESS)
        ->and(PaintingRouteSelector::select($bridge, PaintingRoute::THREAD))->toBe(PaintingRoute::THREAD);
});

it('carries every shared scene across intact, by address and by shared copy', function (bool $shares_memory) {
    $images = SceneImages::build(
        fn(int $bytes) => posi_mem_alloc($bytes),
        fn(int $address, string $bytes) => posi_mem_write($address, $bytes),
    );
    $scenes = PaintingScenes::all($images);

    $sender = new CommandBufferPacker($shares_memory);
    $receiver = new CommandBufferPacker();

    foreach ($scenes as $scene) {
        foreach (array_filter([$scene->buffer, $scene->second_buffer]) as $buffer) {
            $sent = new CommandDump();
            $buffer->play($sent);
            $arrived = new CommandDump();
            $receiver->unpack($sender->pack($buffer))->play($arrived);

            expect($arrived->text())->toBe($sent->text(), $scene->name);
        }
    }

    $images->free(fn(int $address) => posi_mem_free($address));
})->with(['thread' => true, 'process' => false]);

it('copies an image into shared memory for a worker process, once, and sends its address to a thread', function () {
    $address = posi_mem_alloc(16 * 16 * 4);
    posi_mem_write($address, str_repeat(pack('V', 0xFF << 24 | 0x00FF00), 16 * 16));
    $image = new MemoryImage(16, 16, PixelFormat::ARGB8888, new PixelMemory($address, 64));

    $buffer = new CommandBuffer();
    $buffer->fill((new PathBuilder())->rect(0.0, 0.0, 16.0, 16.0)->path(), new ImagePattern($image, new Matrix(1.0, 0.0, 0.0, 1.0, 0.0, 0.0)));
    $buffer->drawImage($image, new Rect(0.0, 0.0, 16.0, 16.0), new Rect(0.0, 0.0, 16.0, 16.0));
    $buffer->finish();

    // The sender owns each shared copy for as long as it lives, so it is kept until the receiver maps it.
    $copier = new CommandBufferPacker(false);
    $by_copy = $copier->pack($buffer);
    $by_address = (new CommandBufferPacker(true))->pack($buffer);

    $images = fn(array $payload) => array_values(array_filter($payload['defs'], fn(array $d) => $d['type'] === 'image'));

    expect($images($by_copy))->toHaveCount(1)
        ->and($images($by_copy)[0]['shared'])->not->toBeNull()
        ->and($images($by_address)[0]['shared'])->toBeNull();

    $received = (new CommandBufferPacker())->unpack($by_copy);
    $copied = array_values(array_filter($received->export()['table'], fn(object $o) => $o instanceof RoutedImage))[0];

    expect($copied)->toBeInstanceOf(RoutedImage::class)
        ->and($copied->memory()->address)->not->toBe($address)
        ->and(posi_mem_read($copied->memory()->address, 16 * 16 * 4))->toBe(posi_mem_read($address, 16 * 16 * 4));

    posi_mem_free($address);
});

it('carries a paragraph\'s text, font, width, alignment and measures to the painting side, and a line as a run without them', function (bool $shares_memory) {
    $font = new FontSource('/fonts/sans.ttf', 1, ['wght' => 500.0], 4);
    $paragraph = new TestSetParagraph('Hamburgefonstiv', $font, 16.0, 6.0, TextAlign::RIGHT);
    $buffer = new CommandBuffer();
    $buffer->glyphs($paragraph, 0.0, 0.0, 0xFF << 24);
    $buffer->glyphs(new TestSetLine('Hamburgefonstiv', $font, 16.0), 0.0, 40.0, 0xFF << 24);
    $buffer->finish();

    $received = (new CommandBufferPacker())->unpack((new CommandBufferPacker($shares_memory))->pack($buffer));
    $table = $received->export()['table'];
    $routed = array_values(array_filter($table, fn(object $o) => $o instanceof RoutedParagraph))[0];
    $line = array_values(array_filter($table, fn(object $o) => $o instanceof RoutedGlyphRun))[0];

    expect($routed->text())->toBe('Hamburgefonstiv')
        ->and($routed->library())->toBe('test')
        ->and($routed->size())->toBe(16.0)
        ->and($routed->font())->toEqual($font)
        ->and($routed->width())->toBe(6.0)
        ->and($routed->align())->toBe(TextAlign::RIGHT)
        ->and($routed->lines())->toBe(3)
        ->and($routed->height())->toBe(48.0)
        ->and($routed->ascent())->toBe(12.0)
        ->and($line->text())->toBe('Hamburgefonstiv')
        ->and($line->font()->instance)->toBe(4);
})->with([
    'a painting thread' => [true],
    'a worker process' => [false],
]);

it('copies the ids and positions of a glyph run into one shared object for a worker process', function () {
    $ids = posi_mem_alloc(3 * 4);
    posi_mem_write($ids, pack('V3', 7, 8, 9));
    $positions = posi_mem_alloc(3 * 16);
    posi_mem_write($positions, pack('e6', 0.0, 0.0, 10.0, 0.0, 20.0, 0.0));

    $run = new OutlineGlyphRun((new PathBuilder())->rect(0.0, 0.0, 4.0, 4.0)->path(), 16.0, 3, $ids, $positions);
    $buffer = new CommandBuffer();
    $buffer->glyphs($run, 0.0, 0.0, 0xFF << 24);
    $buffer->finish();

    $copier = new CommandBufferPacker(false);
    $received = (new CommandBufferPacker())->unpack($copier->pack($buffer));
    $routed = array_values(array_filter($received->export()['table'], fn(object $o) => $o instanceof RoutedGlyphRun))[0];

    expect($routed->glyphs())->not->toBe($ids)
        ->and($routed->positions() % 8)->toBe(0)
        ->and(posi_mem_read($routed->glyphs(), 12))->toBe(pack('V3', 7, 8, 9))
        ->and(posi_mem_read($routed->glyphs(), 48, $routed->positions() - $routed->glyphs()))->toBe(pack('e6', 0.0, 0.0, 10.0, 0.0, 20.0, 0.0));

    posi_mem_free($ids);
    posi_mem_free($positions);
});

it('tells the receiver to forget what the caller dropped, and keeps what it still holds', function () {
    $sender = new CommandBufferPacker();
    $receiver = new CommandBufferPacker();
    $kept = new CommandBuffer();
    $kept->fill((new PathBuilder())->rect(0.0, 0.0, 4.0, 4.0)->path(), 0xFF << 24);
    $kept->finish();
    $receiver->unpack($sender->pack($kept));

    for ($i = 0; $i < 2000; $i++) {
        $buffer = new CommandBuffer();
        $buffer->fill((new PathBuilder())->rect(0.0, 0.0, (float) $i, 4.0)->path(), (0xFF << 24) | $i);
        $buffer->finish();
        $receiver->unpack($sender->pack($buffer));
    }

    // The kept buffer and its path, and the last one-off buffer and its path.
    expect($receiver->receivedCount())->toBe(4)
        ->and($receiver->unpack($sender->pack($kept))->equals($kept))->toBeTrue();
});
