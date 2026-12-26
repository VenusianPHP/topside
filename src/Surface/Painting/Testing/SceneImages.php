<?php

namespace Surface\Painting\Testing;

use Closure;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Image;

/**
 * The images the shared scenes draw, all ARGB8888:
 * - image: 16 x 16, solid green;
 * - mask: 32 x 32, opaque white;
 * - tile: 16 x 16, red over its left 8 columns and blue over its right 8;
 * - wide_mask: 32 x 8, opaque white;
 * - tall_tile: 16 x 16, red over its top 8 rows and blue over its bottom 8, so a tile drawn upside
 *   down shows.
 */
final readonly class SceneImages
{
    /**
     * @param list<int> $addresses the memory build() took, for free()
     */
    public function __construct(
        public Image $image,
        public Image $mask,
        public Image $tile,
        public Image $wide_mask,
        public Image $tall_tile,
        public array $addresses = [],
    ) {}

    /**
     * Images at addresses nothing can read, for recordings that are never painted with pixels.
     */
    public static function placeholders(): self
    {
        return new self(
            new MemoryImage(16, 16, PixelFormat::ARGB8888, new PixelMemory(0x1000, 64)),
            new MemoryImage(32, 32, PixelFormat::ARGB8888, new PixelMemory(0x2000, 128)),
            new MemoryImage(16, 16, PixelFormat::ARGB8888, new PixelMemory(0x3000, 64)),
            new MemoryImage(32, 8, PixelFormat::ARGB8888, new PixelMemory(0x4000, 128)),
            new MemoryImage(16, 16, PixelFormat::ARGB8888, new PixelMemory(0x5000, 64)),
        );
    }

    /**
     * Builds the images in memory the test suite owns.
     *
     * @param Closure(int $bytes): int $allocate
     * @param Closure(int $address, string $bytes): void $write
     */
    public static function build(Closure $allocate, Closure $write): self
    {
        $green = pack('V', 0xFF << 24 | 0x00FF00);
        $white = pack('V', 0xFF << 24 | 0xFFFFFF);
        $tile_row = str_repeat(pack('V', 0xFF << 24 | 0xFF0000), 8).str_repeat(pack('V', 0xFF << 24 | 0x0000FF), 8);
        $tall_tile = str_repeat(pack('V', 0xFF << 24 | 0xFF0000), 16 * 8).str_repeat(pack('V', 0xFF << 24 | 0x0000FF), 16 * 8);

        $made = [];
        $make = function (int $width, int $height, string $pixels) use ($allocate, $write, &$made): MemoryImage {
            $address = $allocate(strlen($pixels));
            $write($address, $pixels);
            $made[] = $address;

            return new MemoryImage($width, $height, PixelFormat::ARGB8888, new PixelMemory($address, $width * 4));
        };

        $image = $make(16, 16, str_repeat($green, 16 * 16));
        $mask = $make(32, 32, str_repeat($white, 32 * 32));
        $tile = $make(16, 16, str_repeat($tile_row, 16));
        $wide_mask = $make(32, 8, str_repeat($white, 32 * 8));
        $tall = $make(16, 16, $tall_tile);

        return new self($image, $mask, $tile, $wide_mask, $tall, $made);
    }

    /**
     * @param Closure(int $address): void $free
     */
    public function free(Closure $free): void
    {
        foreach ($this->addresses as $address) {
            $free($address);
        }
    }
}
