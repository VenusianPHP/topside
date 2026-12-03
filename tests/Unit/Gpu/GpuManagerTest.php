<?php

declare(strict_types=1);

use Surface\Gpu\Gpu;
use Surface\Gpu\PassSpec;
use Surface\Gpu\BufferSpec;
use Surface\Gpu\GpuManager;
use Surface\Gpu\ShaderCode;
use Surface\Gpu\TextureSpec;
use Surface\Gpu\StencilSpec;
use Surface\Gpu\ShaderSource;
use Surface\Gpu\PipelineSpec;
use Surface\Gpu\VertexLayout;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Gpu\BufferUse;
use Surface\Contracts\Gpu\TextureUse;
use Surface\Contracts\Gpu\ShaderStage;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;
use Surface\Contracts\Gpu\CompareFunction;
use Venusian\Topside\Tests\Fakes\Gpu\FakePlace;
use Venusian\Topside\Tests\Fakes\Gpu\FakeDevice;
use Venusian\Topside\Tests\Fakes\Gpu\FakeTexture;
use Venusian\Topside\Tests\Fakes\Gpu\FakeGpuDriver;
use Venusian\Topside\Tests\Fakes\Gpu\FakeSwapTarget;

it('is registered as gpu, once', function (): void {
    expect(app('gpu'))->toBeInstanceOf(GpuManager::class)
        ->and(app(GpuManager::class))->toBe(app('gpu'));
});

it('names no driver of its own', function (): void {
    expect(config('gpu.default'))->toBeNull();
});

it('refuses with no driver named, and lists the registered ones', function (): void {
    Gpu::extend('first', fn () => new FakeGpuDriver());
    Gpu::extend('second', fn () => new FakeGpuDriver());

    expect(fn () => Gpu::device())
        ->toThrow(GpuException::class, 'No GPU driver is named in gpu.default. Registered: first, second.')
        ->and(fn () => Gpu::target(new FakePlace()))
        ->toThrow(GpuException::class, 'No GPU driver is named in gpu.default. Registered: first, second.');
});

it('refuses with no driver named and none registered', function (): void {
    expect(fn () => Gpu::device())->toThrow(GpuException::class, 'Registered: none.');
});

it('gives the device of the driver config names', function (): void {
    config(['gpu.default' => 'fake']);
    Gpu::extend('fake', fn () => new FakeGpuDriver());

    expect(Gpu::device())->toBeInstanceOf(FakeDevice::class)
        ->and(Gpu::device())->toBe(Gpu::driver('fake')->device());
});

it('asks the driver for a target each time, and gives what it answers: the same for the same place', function (): void {
    config(['gpu.default' => 'fake']);
    Gpu::extend('fake', fn () => new FakeGpuDriver());
    $place = new FakePlace();

    $target = Gpu::target($place);

    expect($target)->toBeInstanceOf(FakeSwapTarget::class)
        ->and(Gpu::target($place))->toBe($target)
        ->and(Gpu::target(new FakePlace()))->not->toBe($target)
        ->and(Gpu::driver()->asked)->toBe(3)
        ->and($target->device())->toBe(Gpu::device());
});

it('lets a target go with the lent object the driver keeps it by', function (): void {
    config(['gpu.default' => 'fake']);
    Gpu::extend('fake', fn () => new FakeGpuDriver());
    $place = new FakePlace();
    $gone = WeakReference::create(Gpu::target($place));

    unset($place);

    expect($gone->get())->toBeNull();
});

it('draws on the fake device through the contracts, and presents only what the place takes', function (): void {
    config(['gpu.default' => 'fake']);
    Gpu::extend('fake', fn () => new FakeGpuDriver());
    $place = new FakePlace();
    $device = Gpu::target($place)->device();
    $texture = $device->texture(new TextureSpec(64, 32, TextureFormat::RGBA8, [TextureUse::TARGET]));
    $commands = $device->commands();
    $pass = $commands->render(new PassSpec($texture));
    $pass->uniforms(ShaderStage::FRAGMENT, 0, 'abcd');
    $pass->draw(3);
    $pass->end();
    $commands->submit();

    expect($device->asked)->toBe(['texture 64x32', 'render CLEAR', 'uniforms FRAGMENT 0 of 4', 'draw 3 x1 from 0', 'end', 'submit'])
        ->and(Gpu::target($place)->present($texture))->toBeTrue()
        ->and(fn () => Gpu::target(new FakePlace())->present((new FakeDevice())->texture(new TextureSpec(1, 1, TextureFormat::RGBA8, [TextureUse::TARGET]))))
        ->toThrow(GpuException::class, 'A texture, buffer, sampler, shader or pipeline made by another device was given to this one.');
});

it('refuses code in none of the device\'s languages, and a texture it cannot make, by name', function (): void {
    $device = new FakeDevice();

    expect(fn () => $device->shader(new ShaderCode(ShaderStage::VERTEX, 0, 0, ['other' => new ShaderSource('code', 'main')])))
        ->toThrow(GpuException::class, 'The shader is given in other and the device takes: fake.')
        ->and(fn () => $device->texture(new TextureSpec(8, 8, TextureFormat::BGRA8, [TextureUse::TARGET])))
        ->toThrow(GpuException::class, 'The 8 by 8 BGRA8 texture cannot be made: the fake device renders RGBA8 and DEPTH_STENCIL only.')
        ->and(fn (): PixelMemory => $device->read(new FakeTexture($device, 1, 1, TextureFormat::RGBA8), FormatSpec::bgra8Premultiplied()))
        ->toThrow(GpuException::class, "The RGBA8 texture is not read back as '".FormatSpec::bgra8Premultiplied()->describe()."'.");
});

it('copies pixels into a texture only in its byte order and where they fit', function (): void {
    $device = new FakeDevice();
    $texture = $device->texture(new TextureSpec(8, 8, TextureFormat::RGBA8, [TextureUse::SAMPLED]));
    $owner = new stdClass();
    $copy = $device->commands()->copy();
    $copy->pixels(new PixelMemory(4096, 4, 4, 16, FormatSpec::rgba8Straight(), $owner), $texture, 4, 4);

    expect($device->asked)->toContain('pixels 4x4 at 4, 4')
        ->and(fn () => $copy->pixels(new PixelMemory(4096, 4, 4, 16, FormatSpec::bgra8Premultiplied(), $owner), $texture))
        ->toThrow(GpuException::class, "Pixels in '".FormatSpec::bgra8Premultiplied()->describe()."' are not in the byte order of a RGBA8 texture.")
        ->and(fn () => $copy->pixels(new PixelMemory(4096, 4, 4, 16, FormatSpec::rgba8Premultiplied(), $owner), $texture, 5, 0))
        ->toThrow(GpuException::class, '4 by 4 pixels at 5, 0 do not fit in a 8 by 8 texture.');
});

it('uploads into a buffer only in multiples of four bytes, at an offset that is one', function (): void {
    $device = new FakeDevice();
    $buffer = $device->buffer(new BufferSpec(64, BufferUse::VERTEX));
    $copy = $device->commands()->copy();
    $copy->upload(4096, 16, $buffer, 8);

    expect($device->asked)->toContain('upload 16 at 8')
        ->and(fn () => $copy->upload(4096, 6, $buffer))
        ->toThrow(GpuException::class, "An upload's length and offset are multiples of four bytes, got a length of 6 at an offset of 0.")
        ->and(fn () => $copy->upload(4096, 8, $buffer, 2))
        ->toThrow(GpuException::class, "An upload's length and offset are multiples of four bytes, got a length of 8 at an offset of 2.");
});

it('refuses code and a pipeline the card refuses, by the card\'s own text', function (): void {
    $device = new FakeDevice();
    $shader = $device->shader(new ShaderCode(ShaderStage::VERTEX, 0, 0, ['fake' => new ShaderSource('code', 'main')]));

    expect(fn () => $device->shader(new ShaderCode(ShaderStage::VERTEX, 0, 0, ['fake' => new ShaderSource('refuse', 'run')])))
        ->toThrow(GpuException::class, "The card refused the shader: the fake device refuses 'run'.")
        ->and(fn () => $device->pipeline(new PipelineSpec($shader, $shader, new VertexLayout(), TextureFormat::RGBA8, samples: 4)))
        ->toThrow(GpuException::class, 'The card refused the pipeline: the fake device draws 1 sample, not 4.');
});

it('refuses a pipeline in a pass of another shape, naming what differs', function (): void {
    $device = new FakeDevice();
    $shader = $device->shader(new ShaderCode(ShaderStage::VERTEX, 0, 0, ['fake' => new ShaderSource('code', 'main')]));
    $color = $device->texture(new TextureSpec(8, 8, TextureFormat::RGBA8, [TextureUse::TARGET]));
    $stencil = $device->texture(new TextureSpec(8, 8, TextureFormat::DEPTH_STENCIL, [TextureUse::TARGET]));
    $plain = $device->pipeline(new PipelineSpec($shader, $shader, new VertexLayout(), TextureFormat::RGBA8));
    $stenciled = $device->pipeline(new PipelineSpec($shader, $shader, new VertexLayout(), TextureFormat::RGBA8, stencil: new StencilSpec(CompareFunction::ALWAYS)));
    $pass = $device->commands()->render(new PassSpec($color, stencil: $stencil));

    $pass->pipeline($stenciled);

    expect(fn () => $pass->pipeline($plain))
        ->toThrow(GpuException::class, "The pipeline is for a pass whose stencil target is none, and this pass's is one.")
        ->and(fn () => $device->commands()->render(new PassSpec($color))->pipeline($stenciled))
        ->toThrow(GpuException::class, "The pipeline is for a pass whose stencil target is one, and this pass's is none.");
});

it('takes a stencil reference of 0 to 255 and cuts a scissor to the target', function (): void {
    $device = new FakeDevice();
    $pass = $device->commands()->render(new PassSpec($device->texture(new TextureSpec(8, 8, TextureFormat::RGBA8, [TextureUse::TARGET]))));
    $pass->scissor(-2, 4, 20, 2);

    expect($device->asked)->toContain('scissor 0 4 8 2')
        ->and(fn () => $pass->stencilReference(256))->toThrow(InvalidArgumentException::class, 'A stencil reference is 0 to 255, got 256.')
        ->and(fn () => $pass->stencilReference(-1))->toThrow(InvalidArgumentException::class, 'A stencil reference is 0 to 255, got -1.');
});

it('refuses pixels at a stride that is not a whole number of pixels', function (): void {
    $device = new FakeDevice();
    $texture = $device->texture(new TextureSpec(8, 8, TextureFormat::RGBA8, [TextureUse::SAMPLED]));

    expect(fn () => $device->commands()->copy()->pixels(new PixelMemory(4096, 4, 4, 18, FormatSpec::rgba8Straight(), new stdClass()), $texture))
        ->toThrow(GpuException::class, 'A stride of 18 bytes is not a whole number of pixels.');
});
