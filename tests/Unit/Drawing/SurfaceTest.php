<?php

use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceHost;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;

function surfaceHost(): SurfaceHost
{
    return new class implements SurfaceHost
    {
        public function queueSurface(DrawingSurface $surface): static
        {
            return $this;
        }

        public function unqueueSurface(): static
        {
            return $this;
        }

        public function drawingSurface(): ?DrawingSurface
        {
            return null;
        }

        public function showPixels(DrawingSurface $surface, PixelMemory $pixels, Rect ...$changed): bool
        {
            return false;
        }

        public function logFailure(string $message, array $context = []): void {}
    };
}

function surfaceGeometry(int $width = 1280, int $height = 960): SurfaceGeometry
{
    return new SurfaceGeometry($width, $height, 2.0, PixelFormat::XRGB8888);
}

function surfaceBacking(int $memory = 0x5000): SurfaceBacking
{
    return new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_LAYER, 0x1234), new PixelMemory($memory, 5120));
}

it('starts detached, unclaimed, at generation 0, with nothing to draw on', function() {
    $surface = new PixelSurface();

    expect($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->host())->toBeNull()
        ->and($surface->geometry())->toBeNull()
        ->and($surface->backing())->toBeNull()
        ->and($surface->drawable())->toBeFalse()
        ->and($surface->generation())->toBe(0);
});

it('is claimed by one host and refused to a second', function() {
    $surface = new PixelSurface();
    $first = surfaceHost();
    $second = surfaceHost();

    expect($surface->claim($first))->toBeTrue()
        ->and($surface->claim($second))->toBeFalse()
        ->and($surface->claim($first))->toBeTrue()
        ->and($surface->host())->toBe($first);
});

it('refuses every host call from a host that has not claimed it', function() {
    $surface = new PixelSurface();
    $owner = surfaceHost();
    $other = surfaceHost();
    $surface->claim($owner);

    expect($surface->attach($other, surfaceGeometry(), surfaceBacking()))->toBeFalse()
        ->and($surface->release($other))->toBeFalse();

    $surface->attach($owner, surfaceGeometry(), surfaceBacking());

    expect($surface->reshape($other, surfaceGeometry(640, 480), surfaceBacking()))->toBeFalse()
        ->and($surface->detach($other))->toBeFalse()
        ->and($surface->geometry())->toEqual(surfaceGeometry())
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED);
});

it('refuses to attach for a host that has not claimed it at all', function() {
    $surface = new PixelSurface();

    expect($surface->attach(surfaceHost(), surfaceGeometry(), surfaceBacking()))->toBeFalse()
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->generation())->toBe(0);
});

it('attaches with the geometry and backing its host gives, and counts the attach', function() {
    $surface = new PixelSurface();
    $host = surfaceHost();
    $surface->claim($host);

    expect($surface->attach($host, surfaceGeometry(), surfaceBacking()))->toBeTrue()
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->geometry())->toEqual(surfaceGeometry())
        ->and($surface->backing())->toEqual(surfaceBacking())
        ->and($surface->drawable())->toBeTrue()
        ->and($surface->generation())->toBe(1);
});

it('refuses a second attach while attached', function() {
    $surface = new PixelSurface();
    $host = surfaceHost();
    $surface->claim($host);
    $surface->attach($host, surfaceGeometry(), surfaceBacking());

    expect($surface->attach($host, surfaceGeometry(640, 480), surfaceBacking()))->toBeFalse()
        ->and($surface->geometry())->toEqual(surfaceGeometry())
        ->and($surface->generation())->toBe(1);
});

it('is attached but not drawable while its host reports a size of 0', function() {
    $surface = new ShaderSurface();
    $host = surfaceHost();
    $surface->claim($host);
    $surface->attach($host, surfaceGeometry(0, 0), new SurfaceBacking());

    expect($surface->status())->toBe(AttachmentStatus::ATTACHED)
        ->and($surface->drawable())->toBeFalse();

    $surface->reshape($host, surfaceGeometry(), new SurfaceBacking());

    expect($surface->drawable())->toBeTrue();
});

it('reshapes and raises the generation only when the geometry or backing differs', function() {
    $surface = new PixelSurface();
    $host = surfaceHost();
    $surface->claim($host);
    $surface->attach($host, surfaceGeometry(), surfaceBacking());

    expect($surface->reshape($host, surfaceGeometry(), surfaceBacking()))->toBeTrue()
        ->and($surface->generation())->toBe(1);

    expect($surface->reshape($host, surfaceGeometry(1920, 1080), surfaceBacking()))->toBeTrue()
        ->and($surface->geometry())->toEqual(surfaceGeometry(1920, 1080))
        ->and($surface->generation())->toBe(2);

    expect($surface->reshape($host, surfaceGeometry(1920, 1080), surfaceBacking(0x9000)))->toBeTrue()
        ->and($surface->backing()->memory->address)->toBe(0x9000)
        ->and($surface->generation())->toBe(3);
});

it('refuses to reshape while detached', function() {
    $surface = new PixelSurface();
    $host = surfaceHost();
    $surface->claim($host);

    expect($surface->reshape($host, surfaceGeometry(), surfaceBacking()))->toBeFalse()
        ->and($surface->geometry())->toBeNull();
});

it('detaches still claimed, counts the detach, and refuses a second detach', function() {
    $surface = new PixelSurface();
    $host = surfaceHost();
    $surface->claim($host);
    $surface->attach($host, surfaceGeometry(), surfaceBacking());

    expect($surface->detach($host))->toBeTrue()
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->host())->toBe($host)
        ->and($surface->geometry())->toBeNull()
        ->and($surface->backing())->toBeNull()
        ->and($surface->drawable())->toBeFalse()
        ->and($surface->generation())->toBe(2)
        ->and($surface->detach($host))->toBeFalse()
        ->and($surface->generation())->toBe(2);
});

it('attaches again after a detach with a higher generation', function() {
    $surface = new PixelSurface();
    $host = surfaceHost();
    $surface->claim($host);
    $surface->attach($host, surfaceGeometry(), surfaceBacking());
    $surface->detach($host);

    expect($surface->attach($host, surfaceGeometry(), surfaceBacking()))->toBeTrue()
        ->and($surface->generation())->toBe(3);
});

it('refuses release while attached and frees it for another host once detached', function() {
    $surface = new PixelSurface();
    $first = surfaceHost();
    $second = surfaceHost();
    $surface->claim($first);
    $surface->attach($first, surfaceGeometry(), surfaceBacking());

    expect($surface->release($first))->toBeFalse()
        ->and($surface->host())->toBe($first);

    $surface->detach($first);

    expect($surface->release($first))->toBeTrue()
        ->and($surface->host())->toBeNull()
        ->and($surface->claim($second))->toBeTrue()
        ->and($surface->host())->toBe($second);
});

it('names the graphics API a shader surface asks its host to prepare for, or none', function() {
    expect((new ShaderSurface())->api)->toBeNull()
        ->and((new ShaderSurface('vulkan'))->api)->toBe('vulkan');
});
