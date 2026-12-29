<?php

use Surface\Drawing\CommandDump;
use Surface\Drawing\CommandBuffer;
use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\PaintingDrawerRepository;
use Surface\Painting\Routing\RoutedPainter;
use Surface\Painting\Routing\CommandBufferPacker;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Source;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\DrawingCommands;
use Surface\Contracts\Drawing\Commands\RecordedCommands;
use Surface\Contracts\Drawing\Exceptions\CommandBufferException;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Painting\Exceptions\PaintingException;
use Venusian\Topside\Tests\Fixtures\Painting\ProbeDrawer;
use Venusian\Topside\Tests\Fixtures\Painting\ProbeDrawerProvider;
use Venusian\Topside\Tests\Fixtures\Painting\TestPaintingBridge;
use Venusian\Topside\Tests\Fixtures\Painting\Routing\HeldPaintingWorker;

/*
 * A package's drawer on the painting side: the sixteenth command as it is recorded, compared,
 * dumped, packed and played, a painter handed to its drawer inside a frame and told outside one,
 * and a routed painter's tell() kept in its place among the frames. No thread is started and
 * nothing is timed: the routes themselves are in the three route files.
 */

/**
 * @return array{0: \Venusian\Topside\Tests\Fixtures\Painting\TestPainter, 1: ProbeDrawer}
 */
function drawerPainter(string $name = 'main'): array
{
    $drawer = new ProbeDrawer();
    test()->app->registerInstance(PaintingDrawerRepository::class, (new PaintingDrawerRepository())->register('probe', $drawer));

    $bridge = new TestPaintingBridge(test()->app);
    $bridge->bringOnline();
    $painter = $bridge->painter($name);
    $painter->prepare(new SurfaceGeometry(32, 32));

    return [$painter, $drawer];
}

function drawerFrame(string $drawer = 'probe', string $values = "\x01\x02\x00"): CommandBuffer
{
    $buffer = new CommandBuffer();
    $buffer->fillRect(0.0, 0.0, 8.0, 8.0, 0xFF << 24 | 0x111111);
    $buffer->drawWith($drawer, $values);
    $buffer->fillRect(8.0, 8.0, 8.0, 8.0, 0xFF << 24 | 0x222222);
    $buffer->finish();

    return $buffer;
}

it('records the command, and a recording that holds one is taken to paint its whole clip', function () {
    $buffer = new CommandBuffer();
    $buffer->fillRect(0.0, 0.0, 8.0, 8.0, 0xFF << 24 | 0x111111);

    expect($buffer->paintsWholeClip())->toBeFalse();

    $buffer->drawWith('probe', "\x00\xFF");

    expect($buffer->count())->toBe(2)
        ->and($buffer->paintsWholeClip())->toBeTrue()
        ->and(fn () => $buffer->drawWith(''))->toThrow(CommandBufferException::class, 'no name');

    $buffer->finish();

    expect(fn () => $buffer->drawWith('probe'))->toThrow(CommandBufferException::class, 'finished');
});

it('dumps the drawer\'s name and the length of its values', function () {
    $dump = new CommandDump();
    drawerFrame('probe', "\x01\x02\x00")->play($dump);

    expect($dump->lines())->toHaveCount(3)
        ->and($dump->lines()[1])->toBe('draw-with probe values=3');
});

it('holds two recordings equal when the names and the values are, compared as bytes', function () {
    expect(drawerFrame()->equals(drawerFrame()))->toBeTrue()
        ->and(drawerFrame('probe', 'a')->equals(drawerFrame('probe', 'b')))->toBeFalse()
        ->and(drawerFrame('probe', 'a')->equals(drawerFrame('other', 'a')))->toBeFalse()
        // Two strings PHP holds loosely equal as numbers are different bytes.
        ->and(drawerFrame('probe', '1e3')->equals(drawerFrame('probe', '1000')))->toBeFalse();
});

it('packs the command across a route with its bytes as they were, and forgets it with its recording', function (bool $shares_memory) {
    $sender = new CommandBufferPacker($shares_memory);
    $receiver = new CommandBufferPacker($shares_memory);
    $values = "\x00\xFF\x7F binary \x01";
    $buffer = drawerFrame('probe', $values);

    // What crosses is what a channel or a pipe carries: scalars and arrays, nothing else.
    $payload = unserialize(serialize($sender->pack($buffer)));
    $unpacked = $receiver->unpack($payload);

    expect($unpacked->equals($buffer))->toBeTrue()
        ->and($unpacked->paintsWholeClip())->toBeTrue()
        ->and($receiver->receivedCount())->toBe(2);

    $dump = new CommandDump();
    $unpacked->play($dump);

    expect($dump->lines()[1])->toBe('draw-with probe values='.strlen($values));

    unset($buffer);
    $next = drawerFrame('probe', 'next');
    $receiver->unpack(unserialize(serialize($sender->pack($next))));

    expect($receiver->receivedCount())->toBe(2);
})->with(['a thread, which shares memory' => true, 'a process, which does not' => false]);

it('leaves the command out when a recording is played onto something that takes no drawers', function () {
    $taker = new class implements DrawingCommands {
        /** @var list<string> */
        public array $taken = [];

        public function paint(int|Source $source, BlendMode $blend = BlendMode::NORMAL): void
        {
            $this->taken[] = 'paint';
        }

        public function fillRect(float $x, float $y, float $width, float $height, int|Source $source, BlendMode $blend = BlendMode::NORMAL): void
        {
            $this->taken[] = 'fillRect';
        }

        public function fill(Path $path, int|Source $source, FillRule $rule = FillRule::NON_ZERO, BlendMode $blend = BlendMode::NORMAL): void
        {
            $this->taken[] = 'fill';
        }

        public function stroke(Path $path, Stroke $stroke, int|Source $source, BlendMode $blend = BlendMode::NORMAL): void
        {
            $this->taken[] = 'stroke';
        }

        public function glyphs(GlyphRun $run, float $x, float $y, int|Source $source, BlendMode $blend = BlendMode::NORMAL): void
        {
            $this->taken[] = 'glyphs';
        }

        public function drawImage(Image $image, Rect $from, Rect $onto, float $opacity = 1.0, ImageFilter $filter = ImageFilter::BILINEAR, BlendMode $blend = BlendMode::NORMAL): void
        {
            $this->taken[] = 'drawImage';
        }

        public function mask(Image $mask, float $x, float $y, int|Source $source, BlendMode $blend = BlendMode::NORMAL): void
        {
            $this->taken[] = 'mask';
        }

        public function drawBuffer(RecordedCommands $buffer): void
        {
            $this->taken[] = 'drawBuffer';
        }

        public function save(): void
        {
            $this->taken[] = 'save';
        }

        public function restore(): void
        {
            $this->taken[] = 'restore';
        }

        public function transform(Matrix $matrix): void
        {
            $this->taken[] = 'transform';
        }

        public function clipRect(float $x, float $y, float $width, float $height): void
        {
            $this->taken[] = 'clipRect';
        }

        public function clipPath(Path $path, FillRule $rule = FillRule::NON_ZERO): void
        {
            $this->taken[] = 'clipPath';
        }

        public function beginLayer(float $opacity = 1.0, BlendMode $blend = BlendMode::NORMAL): void
        {
            $this->taken[] = 'beginLayer';
        }

        public function endLayer(): void
        {
            $this->taken[] = 'endLayer';
        }
    };

    drawerFrame()->play($taker);

    expect($taker->taken)->toBe(['fillRect', 'fillRect']);
});

it('hands the painter to its drawer inside the frame, in order, between a save and a restore', function () {
    [$painter, $drawer] = drawerPainter();

    expect($painter->render(drawerFrame()))->toBeTrue()
        ->and($drawer->journal)->toBe(['draw:main:PAINTING:010200'])
        // The drawer left a save of its own open: it is restored for it, then the painter's own.
        ->and(array_column($painter->calls, 'op'))->toBe([
            'begin', 'fillRect', 'save', 'fillRect', 'save', 'transform', 'restore', 'restore', 'fillRect', 'end',
        ])
        ->and($painter->status())->toBe(PaintingStatus::READY);
});

it('draws nothing for a name no provider registered, and logs it once', function () {
    [$painter] = drawerPainter();
    $log = test()->app->make('log');

    expect($painter->render(drawerFrame('nobody')))->toBeTrue()
        ->and($painter->render(drawerFrame('nobody')))->toBeTrue()
        ->and(array_column($painter->calls, 'op'))->toBe(['begin', 'fillRect', 'fillRect', 'end', 'begin', 'fillRect', 'fillRect', 'end']);

    $logged = array_filter($log->warnings, fn (array $warning) => str_contains($warning['message'], 'drew nothing with drawer [nobody]'));

    expect($logged)->toHaveCount(1);
});

it('fails the frame of a drawer that throws, with what it threw, and paints the next one', function () {
    [$painter, $drawer] = drawerPainter();

    expect(fn () => $painter->render(drawerFrame('probe', 'throw')))->toThrow(RuntimeException::class, 'The probe drawer threw.')
        ->and($painter->status())->toBe(PaintingStatus::READY)
        // Its frame was ended, and the save before the drawer was restored.
        ->and(array_column($painter->calls, 'op'))->toBe(['begin', 'fillRect', 'save', 'restore', 'end']);

    expect($painter->render(drawerFrame()))->toBeTrue()
        ->and($drawer->journal)->toBe(['draw:main:PAINTING:7468726f77', 'draw:main:PAINTING:010200']);
});

it('tells a drawer outside a frame and answers what it answered', function () {
    [$painter, $drawer] = drawerPainter();

    expect($painter->tell('probe', "\x00\xFFab"))->toBe('kept:4')
        ->and($drawer->journal)->toBe(['told:main:READY:00ff6162'])
        ->and(fn () => $painter->tell('nobody', 'x'))->toThrow(PaintingException::class, 'has no drawer [nobody]')
        ->and(fn () => $painter->tell('probe', 'throw'))->toThrow(RuntimeException::class, 'The probe drawer threw when told.');

    $painter->begin();

    expect(fn () => $painter->tell('probe', 'x'))->toThrow(PaintingException::class, 'it is inside a frame');

    $painter->end();
});

it('tells each drawer it was handed to as it is released, once', function () {
    [$painter, $drawer] = drawerPainter();

    $painter->render(drawerFrame());
    $painter->release();
    $painter->release();

    expect($drawer->journal)->toBe(['draw:main:PAINTING:010200', 'released:main'])
        ->and($painter->status())->toBe(PaintingStatus::UNPREPARED);
});

it('serves every painter of its side with the one drawer', function () {
    [$first, $drawer] = drawerPainter('first');
    $bridge = new TestPaintingBridge(test()->app);
    $second = $bridge->painter('second');
    $second->prepare(new SurfaceGeometry(32, 32));

    $first->render(drawerFrame('probe', 'a'));
    $second->render(drawerFrame('probe', 'b'));
    $second->release();

    expect($drawer->journal)->toBe(['draw:first:PAINTING:61', 'draw:second:PAINTING:62', 'released:second']);
});

it('registers the provider config names for a drawer, and makes the drawer when it is first asked for', function () {
    test()->app['config']['painting.drawers'] = ['probe' => ProbeDrawerProvider::class, 'missing' => 'No\\Such\\Provider'];
    (new PaintingServiceProvider(test()->app))->register();

    $drawers = test()->app->make(PaintingDrawerRepository::class);

    expect($drawers->names())->toBe(['probe'])
        ->and($drawers->registered('probe'))->toBeTrue()
        ->and($drawers->drawer('probe'))->toBeInstanceOf(ProbeDrawer::class)
        ->and($drawers->drawer('probe'))->toBe($drawers->drawer('probe'))
        ->and($drawers->drawer('missing'))->toBeNull();
});

it('tells a routed painter\'s drawer at once when no frame is in flight', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $routed = new RoutedPainter('main', $worker, $loop);

    $told = $routed->tell('probe', 'upload');

    expect($worker->told)->toBe([['probe', 'upload']])
        ->and($told->settled())->toBeFalse();

    $worker->letGo('telling', 'kept:6');

    expect($loop->await($told))->toBe('kept:6');
});

it('keeps what a routed painter is told in its place among the frames', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $routed = new RoutedPainter('main', $worker, $loop);

    $first = $routed->submit(drawerFrame('probe', 'a'));
    $during_first = $routed->tell('probe', 'during the first');
    $second = $routed->submit(drawerFrame('probe', 'b'));
    $after_second = $routed->tell('probe', 'after the second');
    $third = $routed->submit(drawerFrame('probe', 'c'));
    $after_third = $routed->tell('probe', 'after the third');

    // One frame is in flight; nothing told is sent ahead of it.
    expect($worker->calls)->toBe(['attaching', 'render'])
        ->and($worker->told)->toBe([])
        ->and($loop->await($second)->dropped)->toBeTrue();

    $worker->letGo('render', new PaintingFrameResult(true));

    // The first frame is back: what was told before the frame that waits goes, then that frame.
    expect($loop->await($first)->ok)->toBeTrue()
        ->and($worker->told)->toBe([['probe', 'during the first'], ['probe', 'after the second']])
        ->and($worker->calls)->toBe(['attaching', 'render', 'telling', 'telling', 'render'])
        ->and($after_third->settled())->toBeFalse();

    $worker->letGo('render', new PaintingFrameResult(true));

    expect($loop->await($third)->ok)->toBeTrue()
        ->and($worker->told)->toBe([['probe', 'during the first'], ['probe', 'after the second'], ['probe', 'after the third']]);

    $worker->letGo('telling', 'one');
    $worker->letGo('telling', 'two');
    $worker->letGo('telling', 'three');

    expect($loop->await($during_first))->toBe('one')
        ->and($loop->await($after_second))->toBe('two')
        ->and($loop->await($after_third))->toBe('three');
});

it('rejects what a routed painter was told and had not sent when it is released', function () {
    $loop = testLoop();
    $worker = new HeldPaintingWorker($loop);
    $routed = new RoutedPainter('main', $worker, $loop);

    $routed->submit(drawerFrame());
    $told = $routed->tell('probe', 'too late');
    $routed->releasing();

    $refused = null;
    $told->error(function (Throwable $reason) use (&$refused): void {
        $refused = $reason;
    });
    $loop->await($loop->defer(fn () => true));

    expect($worker->told)->toBe([])
        ->and($told->rejected())->toBeTrue()
        ->and($refused)->toBeInstanceOf(PaintingException::class)
        ->and($refused->getMessage())->toContain('was released before drawer [probe] was told');
});
