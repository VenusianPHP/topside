<?php

use Surface\Painting\PaintingServiceProvider;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\Computes;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\BufferUse;
use Surface\Contracts\Painting\Shading\DataFormat;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\BufferBinding;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderSets;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestComputingPainter;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderPaintingBridge;

/*
 * Shaders run for their numbers. The painter calls no graphics language: each test reads what the
 * package's hooks were handed, and what was refused.
 */

function computingPainter(): TestComputingPainter
{
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->computes = true;
    $bridge->bringOnline();

    /** @var TestComputingPainter $painter */
    $painter = $bridge->painter('shaded');
    $painter->data_side = 64;
    $painter->load(TestShaderSets::everyRole());
    $painter->load(new ShaderSet('numbers', new Shader('double', null, [
        new ShaderSource('test-language', ShaderStage::COMPUTE, 'compute:double', group: [4, 1, 1]),
    ])));
    $painter->prepare(new SurfaceGeometry(100, 80));
    $painter->calls = [];

    return $painter;
}

it('makes a buffer of a size, filled from a string or from an address, or holding nothing yet', function () {
    $painter = computingPainter();
    $empty = $painter->buffer(64);
    $filled = $painter->buffer(4, 'abcd');
    $spanned = $painter->buffer(16, new MemorySpan(4096, 16));
    $made = $painter->hooks('makeComputeBuffer');

    expect([$empty->bytes(), $filled->bytes(), $spanned->bytes()])->toBe([64, 4, 16])
        ->and([$made[0]['bytes'], $made[0]['from']])->toBe([64, null])
        ->and($made[1]['from'])->toBe('abcd')
        ->and($made[2]['from']->address)->toBe(4096);
});

it('hands its package the groups, the values and what each binding is for', function () {
    $painter = computingPainter();
    $read = $painter->buffer(16);
    $written = $painter->buffer(16);
    $table = $painter->data("\1\2", DataFormat::UBYTE, 2, 1);

    expect($painter->compute('double', 3, 2, 1, 'values', [1 => new BufferBinding($read, BufferUse::READ), 2 => $written], [3 => $table]))->toBeTrue();

    $compute = $painter->hooks('runCompute')[0]['compute'];

    expect($compute->program->program)->toBe('compute:double')
        ->and($compute->groups)->toBe([3, 2, 1])
        ->and($compute->values)->toBe('values')
        ->and($compute->buffers)->toBe([1 => [$read->native, BufferUse::READ], 2 => [$written->native, BufferUse::WRITE]])
        ->and($compute->textures)->toBe([3 => [$table->native, ImageFilter::NEAREST, Spread::PAD]]);
});

it('ends the open pass to compute or to write a buffer, and the next draw opens it again', function (string $what) {
    $painter = computingPainter();
    $buffer = $painter->buffer(16);
    $painter->begin();
    $painter->draw('glow', null, 4);
    $painter->calls = [];
    $did = ($what === 'compute') ? $painter->compute('double', 1, buffers: [1 => $buffer]) : $painter->write($buffer, 'abcd', 4);
    $painter->draw('glow', null, 4);

    expect($did)->toBeTrue()
        ->and(array_column($painter->calls, 'hook'))->toBe(['endPass', ($what === 'compute') ? 'runCompute' : 'writeComputeBuffer', 'beginPass', 'drawMesh']);

    $painter->end();
})->with(['compute', 'write']);

it('binds a buffer to a draw among its textures', function () {
    $painter = computingPainter();
    $buffer = $painter->buffer(16);
    $table = $painter->data("\1\2", DataFormat::UBYTE, 2, 1);
    $painter->begin();

    expect($painter->draw('glow', null, 4, textures: [1 => $table, 2 => $buffer]))->toBeTrue();

    $painter->end();
    $draw = $painter->draws()[0];

    expect($draw->buffers)->toBe([2 => $buffer->native])
        ->and(array_keys($draw->textures))->toBe([1]);
});

it('settles a read back once its library is done, and not before', function () {
    $painter = computingPainter();
    $seen = [];
    $first = $painter->reading($painter->buffer(16));
    $second = $painter->reading($painter->buffer(32));
    $first->then(function (?MemorySpan $at) use (&$seen): void { $seen[] = $at->length; });
    $second->then(function (?MemorySpan $at) use (&$seen): void { $seen[] = $at->length; });

    expect($first->settled())->toBeFalse()
        ->and($seen)->toBe([]);

    $painter->working = false;

    expect($second->settled())->toBeTrue()
        ->and($seen)->toBe([16, 32])
        ->and($first->fulfilled())->toBeTrue();
});

it('waits for its library when a read back is waited for', function () {
    $painter = computingPainter();
    $length = $painter->reading($painter->buffer(16))->then(fn (?MemorySpan $at) => $at?->length ?? 'lost');

    expect($length->wait())->toBe(16);

    $painter->fails = true;

    expect($painter->reading($painter->buffer(16))->wait())->toBeNull();
});

it('lends the same memory again to the next read of a buffer, and other memory to one that overlaps it', function () {
    $painter = computingPainter();
    $buffer = $painter->buffer(16);
    $first = $painter->reading($buffer)->wait();
    $again = $painter->reading($buffer);
    $overlapping = $painter->reading($buffer);

    expect($again->wait()->address)->toBe($first->address)
        ->and($overlapping->wait()->address)->not->toBe($first->address)
        ->and($painter->hooks('freeRead'))->toHaveCount(1);

    unset($buffer);
    $painter->begin();
    $painter->end();

    expect($painter->hooks('freeRead'))->toHaveCount(2)
        ->and($painter->hooks('freeComputeBuffer'))->toHaveCount(1);
});

it('hands on what a callback of a read back throws, and what one makes of it', function () {
    $painter = computingPainter();
    $painter->working = false;
    $thrown = $painter->reading($painter->buffer(4))->then(fn () => throw new RuntimeException('no'));
    $always = 0;

    expect(fn () => $thrown->wait())->toThrow(RuntimeException::class, 'no')
        ->and($thrown->rejected())->toBeTrue()
        ->and($thrown->error(fn (Throwable $e) => $e->getMessage())->wait())->toBe('no')
        ->and(function () use ($thrown, &$always): void {
            $thrown->finally(function () use (&$always): void { $always++; })->wait();
        })->toThrow(RuntimeException::class, 'no')
        ->and($always)->toBe(1);
});

it('waits for a read back that is under way before it is released', function () {
    $painter = computingPainter();
    $buffer = $painter->buffer(16);
    $read = $painter->reading($buffer);
    $painter->release();

    expect($read->fulfilled())->toBeTrue()
        ->and($painter->hooks('freeComputeBuffer')[0]['native'])->toBe($buffer->native)
        ->and($painter->write($buffer, 'abcd'))->toBeFalse();
});

it('lets a buffer go once nothing holds it', function () {
    $painter = computingPainter();
    $kept = $painter->buffer(4);
    $dropped = $painter->buffer(8);
    $native = $dropped->native;
    unset($dropped);
    $painter->begin();
    $painter->end();

    expect(array_column($painter->hooks('freeComputeBuffer'), 'native'))->toBe([$native])
        ->and($painter->write($kept, 'abcd'))->toBeTrue();
});

it('refuses what cannot be done, and logs each reason once', function (Closure $ask, string $reason) {
    $painter = computingPainter();
    $painter->compute_limits = ['bytes' => 1024, 'groups' => [8, 8, 8]];
    $first = $ask($painter);
    $ask($painter);

    expect($first)->toBeIn([null, false])
        ->and(count(array_filter(test()->app['log']->warnings, fn (array $said) => str_contains($said['message'], $reason))))->toBe(1)
        ->and(array_intersect(array_column($painter->calls, 'hook'), ['runCompute', 'writeComputeBuffer', 'startRead']))->toBe([]);
})->with([
    'a size below one' => [fn (Computes $p) => $p->buffer(0), 'a buffer is at least one byte, not 0'],
    'more than the library holds' => [fn (Computes $p) => $p->buffer(2048), 'its library holds at most 1024 bytes'],
    'bytes of another length' => [fn (Computes $p) => $p->buffer(8, 'abcd'), 'it was given 4 bytes for a buffer of 8'],
    'words that are not whole' => [fn (Computes $p) => $p->write($p->buffer(8), 'abc'), 'are not whole 32-bit words'],
    'a write past the end' => [fn (Computes $p) => $p->write($p->buffer(8), 'abcdefgh', 4), 'bytes 4 to 12 run past the 8 it holds'],
    'a shader that is not loaded' => [fn (Computes $p) => $p->compute('nothing', 1), 'did not compute with shader [nothing]'],
    'a shader that draws' => [fn (Computes $p) => $p->compute('glow', 1), 'did not compute with shader [glow]'],
    'no groups' => [fn (Computes $p) => $p->compute('double', 1, 0), '1 by 0 by 1 groups'],
    'more groups than it runs' => [fn (Computes $p) => $p->compute('double', 9), 'are more than the 8 by 8 by 8'],
    'a buffer where the values are' => [fn (Computes $p) => $p->compute('double', 1, buffers: [0 => $p->buffer(4)]), "binding 0 is the shader's block of values"],
]);

it('refuses a buffer of another painter', function () {
    $painter = computingPainter();
    $other = computingPainter()->buffer(16);

    expect($painter->write($other, 'abcd'))->toBeFalse()
        ->and($painter->compute('double', 1, buffers: [1 => $other]))->toBeFalse()
        ->and($painter->reading($other)->wait())->toBeNull();
});

it('reads nothing back inside a frame, and draws with no shader that computes', function () {
    $painter = computingPainter();
    $buffer = $painter->buffer(16);
    $painter->begin();

    expect($painter->reading($buffer)->wait())->toBeNull()
        ->and($painter->draw('double', null, 4))->toBeFalse();

    $painter->end();
});

it('is no part of a painter whose package does not compute', function () {
    (new PaintingServiceProvider(test()->app))->register();
    $bridge = new TestShaderPaintingBridge(test()->app);
    $bridge->bringOnline();
    $painter = $bridge->painter('shaded');
    $painter->load(TestShaderSets::everyRole());
    $painter->prepare(new SurfaceGeometry(100, 80));
    $buffer = computingPainter()->buffer(16);
    $painter->begin();

    expect($painter)->not->toBeInstanceOf(Computes::class)
        ->and($painter->draw('glow', null, 4, textures: [1 => $buffer]))->toBeFalse();

    $painter->end();
});
