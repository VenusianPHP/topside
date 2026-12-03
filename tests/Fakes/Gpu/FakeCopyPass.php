<?php

namespace Venusian\Topside\Tests\Fakes\Gpu;

use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\CopyPass;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;

/**
 * A copy pass of the fake device's: it records what it is asked and reads no address. pixels() takes memory in the
 * texture's byte order, premultiplied or straight, that fits at the place asked.
 */
class FakeCopyPass implements CopyPass
{
    public function __construct(protected readonly FakeDevice $device) {}

    public function upload(int $address, int $length, Buffer $into, int $offset = 0): void
    {
        if ($length % 4 !== 0 || $offset % 4 !== 0) {
            throw GpuException::uploadNotInFours($length, $offset);
        }
        $this->device->asked[] = "upload {$length} at {$offset}";
    }

    public function pixels(PixelMemory $from, Texture $into, int $x = 0, int $y = 0): void
    {
        if ($from->stride % 4 !== 0) {
            throw GpuException::strideNotInPixels($from->stride);
        }
        $orders = match ($into->format()) {
            TextureFormat::RGBA8 => [FormatSpec::rgba8Premultiplied(), FormatSpec::rgba8Straight()],
            TextureFormat::BGRA8 => [FormatSpec::bgra8Premultiplied(), FormatSpec::bgra8Straight()],
            TextureFormat::DEPTH_STENCIL => [],
        };
        if (! array_filter($orders, static fn (FormatSpec $order): bool => $order->equals($from->format))) {
            throw GpuException::pixelsNotInOrder($from->format, $into->format());
        }
        [$width, $height] = $into->size();
        if ($x < 0 || $y < 0 || $x + $from->width > $width || $y + $from->height > $height) {
            throw GpuException::pixelsDoNotFit($from->width, $from->height, $x, $y, $width, $height);
        }
        $this->device->asked[] = "pixels {$from->width}x{$from->height} at {$x}, {$y}";
    }

    public function end(): void
    {
        $this->device->asked[] = 'end';
    }
}
