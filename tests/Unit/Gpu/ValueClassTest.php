<?php

declare(strict_types=1);

use Surface\Gpu\PassSpec;
use Surface\Gpu\BufferSpec;
use Surface\Gpu\ShaderCode;
use Surface\Gpu\StencilSpec;
use Surface\Gpu\TextureSpec;
use Surface\Gpu\ShaderSource;
use Surface\Gpu\PipelineSpec;
use Surface\Gpu\VertexBuffer;
use Surface\Gpu\VertexLayout;
use Surface\Gpu\VertexAttribute;
use Surface\Contracts\Gpu\BufferUse;
use Surface\Contracts\Gpu\TextureUse;
use Surface\Contracts\Gpu\VertexRate;
use Surface\Contracts\Gpu\ShaderStage;
use Surface\Contracts\Gpu\VertexFormat;
use Surface\Contracts\Gpu\TextureFormat;
use Surface\Contracts\Gpu\CompareFunction;
use Venusian\Topside\Tests\Fakes\Gpu\FakeHandle;
use Venusian\Topside\Tests\Fakes\Gpu\FakeDevice;
use Venusian\Topside\Tests\Fakes\Gpu\FakeTexture;

it('keeps a texture\'s uses once each, and refuses a texture of no size, no sample or no use', function (): void {
    $spec = new TextureSpec(4, 4, TextureFormat::RGBA8, [TextureUse::TARGET, TextureUse::SAMPLED, TextureUse::TARGET]);

    expect($spec->uses)->toBe([TextureUse::TARGET, TextureUse::SAMPLED])
        ->and($spec->uses(TextureUse::SAMPLED))->toBeTrue()
        ->and(fn () => new TextureSpec(0, 4, TextureFormat::RGBA8, [TextureUse::TARGET]))->toThrow(InvalidArgumentException::class, 'at least 1 by 1')
        ->and(fn () => new TextureSpec(4, 4, TextureFormat::RGBA8, [TextureUse::TARGET], 0))->toThrow(InvalidArgumentException::class, '1 sample or more')
        ->and(fn () => new TextureSpec(4, 4, TextureFormat::RGBA8, []))->toThrow(InvalidArgumentException::class, 'at least one use')
        ->and(fn () => new TextureSpec(4, 4, TextureFormat::RGBA8, ['TARGET']))->toThrow(InvalidArgumentException::class, 'TextureUse cases, got string');
});

it('refuses a buffer of no length', function (): void {
    expect(fn () => new BufferSpec(0, BufferUse::VERTEX))->toThrow(InvalidArgumentException::class, '1 byte or more, got 0');
});

it('keeps a shader\'s sources by language, each with its entry point, and refuses a negative count or no source', function (): void {
    $code = new ShaderCode(ShaderStage::FRAGMENT, 1, 2, ['first' => new ShaderSource('a', 'run'), 'second' => new ShaderSource('b', 'main')]);

    expect($code->languages())->toBe(['first', 'second'])
        ->and($code->sources['first']->entryPoint)->toBe('run')
        ->and(fn () => new ShaderCode(ShaderStage::VERTEX, -1, 0, ['first' => new ShaderSource('a', 'main')]))->toThrow(InvalidArgumentException::class, '0 slots or more')
        ->and(fn () => new ShaderCode(ShaderStage::VERTEX, 0, 0, []))->toThrow(InvalidArgumentException::class, 'at least one language')
        ->and(fn () => new ShaderCode(ShaderStage::VERTEX, 0, 0, ['first' => 'a']))->toThrow(InvalidArgumentException::class, "A shader's sources are ShaderSource, keyed by the language's name.");
});

it('refuses a shader source with no code or no entry point', function (): void {
    expect(fn () => new ShaderSource('', 'main'))->toThrow(InvalidArgumentException::class, 'A shader source has its code.')
        ->and(fn () => new ShaderSource('code', ''))->toThrow(InvalidArgumentException::class, 'A shader source names its entry point.');
});

it('refuses to sample a stencil texture or a multisampled one', function (): void {
    expect(fn () => new TextureSpec(4, 4, TextureFormat::DEPTH_STENCIL, [TextureUse::TARGET, TextureUse::SAMPLED]))
        ->toThrow(InvalidArgumentException::class, 'A DEPTH_STENCIL texture is never sampled.')
        ->and(fn () => new TextureSpec(4, 4, TextureFormat::RGBA8, [TextureUse::TARGET, TextureUse::SAMPLED], 4))
        ->toThrow(InvalidArgumentException::class, 'A texture of 4 samples is never sampled; resolve it into one that is.')
        ->and(new TextureSpec(4, 4, TextureFormat::DEPTH_STENCIL, [TextureUse::TARGET], 4)->samples)->toBe(4);
});

it('holds vertex buffers read for each vertex and for each instance, and refuses an attribute that reads no buffer or shares a location', function (): void {
    $layout = new VertexLayout(
        [new VertexBuffer(8), new VertexBuffer(16, VertexRate::INSTANCE)],
        [new VertexAttribute(0, 0, VertexFormat::FLOAT2), new VertexAttribute(1, 1, VertexFormat::FLOAT4)],
    );

    expect($layout->buffers[1]->rate)->toBe(VertexRate::INSTANCE)
        ->and(fn () => new VertexBuffer(0))->toThrow(InvalidArgumentException::class, '1 byte or more')
        ->and(fn () => new VertexAttribute(-1, 0, VertexFormat::FLOAT))->toThrow(InvalidArgumentException::class, '0 or more')
        ->and(fn () => new VertexLayout([new VertexBuffer(8)], [new VertexAttribute(0, 1, VertexFormat::FLOAT)]))->toThrow(InvalidArgumentException::class, 'reads buffer 1; the layout has 1')
        ->and(fn () => new VertexLayout([new VertexBuffer(8)], [new VertexAttribute(0, 0, VertexFormat::FLOAT), new VertexAttribute(0, 0, VertexFormat::FLOAT2, 4)]))->toThrow(InvalidArgumentException::class, 'Two attributes are at location 0');
});

it('refuses a stencil mask outside a byte', function (): void {
    expect(fn () => new StencilSpec(CompareFunction::ALWAYS, 256))->toThrow(InvalidArgumentException::class, '0 to 255');
});

it('refuses a pipeline that draws into the stencil format or has no sample', function (): void {
    $shader = new FakeHandle();

    expect(new PipelineSpec($shader, $shader, new VertexLayout(), TextureFormat::RGBA8)->writesColor)->toBeTrue()
        ->and(fn () => new PipelineSpec($shader, $shader, new VertexLayout(), TextureFormat::DEPTH_STENCIL))->toThrow(InvalidArgumentException::class, 'not DEPTH_STENCIL')
        ->and(fn () => new PipelineSpec($shader, $shader, new VertexLayout(), TextureFormat::RGBA8, samples: 0))->toThrow(InvalidArgumentException::class, '1 sample or more');
});

it('refuses a pass whose color target is the stencil format, or whose stencil target is not, or a stencil clear outside a byte', function (): void {
    $device = new FakeDevice();
    $color = new FakeTexture($device, 4, 4, TextureFormat::RGBA8);
    $stencil = new FakeTexture($device, 4, 4, TextureFormat::DEPTH_STENCIL);

    expect(new PassSpec($color, stencil: $stencil)->clear->alpha)->toBe(0.0)
        ->and(fn () => new PassSpec($stencil))->toThrow(InvalidArgumentException::class, 'not DEPTH_STENCIL')
        ->and(fn () => new PassSpec($color, resolve: $stencil))->toThrow(InvalidArgumentException::class, 'not DEPTH_STENCIL')
        ->and(fn () => new PassSpec($color, stencil: $color))->toThrow(InvalidArgumentException::class, 'stencil target is DEPTH_STENCIL, got RGBA8')
        ->and(fn () => new PassSpec($color, stencil: $stencil, stencilClear: 256))->toThrow(InvalidArgumentException::class, '0 to 255, got 256');
});
