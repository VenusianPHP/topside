<?php

namespace Surface\Images\Testing;

use Closure;
use Surface\Drawing\CommandBuffer;
use Surface\Painting\Testing\SamplePoint;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Images\DecodedImage;
use Surface\Contracts\Painting\PaintingBridge;
use Surface\Contracts\Drawing\Commands\ImageFilter;

/**
 * The image files every decoder is checked with, for an image package's test suite. Each is 32 x 32 in
 * four flat 16 x 16 quarters: top left, top right, bottom left, bottom right.
 *
 * - opaque.png: red, green, blue and white, all opaque;
 * - alpha.png: opaque red, half-clear green, half-clear blue, fully clear;
 * - opaque.jpg: opaque.png saved at the highest quality.
 *
 * The suite owns the memory it reads through: it hands over closures that read and, for a painter's
 * target, allocate and free it.
 */
final class ImageFixtures
{
    /**
     * Each file's centre colours, premultiplied ARGB8888, and how far a channel may differ: 1 for the
     * rounding of a partly clear pixel, 2 for a JPEG's inverse transform and colour conversion.
     *
     * @return array<string, array{colours: list<int>, tolerance: int}>
     */
    public static function files(): array
    {
        return [
            'opaque.png' => ['colours' => [0xFF << 24 | 0xFF0000, 0xFF << 24 | 0x00FF00, 0xFF << 24 | 0x0000FF, 0xFF << 24 | 0xFFFFFF], 'tolerance' => 0],
            'alpha.png' => ['colours' => [0xFF << 24 | 0xFF0000, 0x80 << 24 | 0x008000, 0x80 << 24 | 0x000080, 0x00000000], 'tolerance' => 1],
            'opaque.jpg' => ['colours' => [0xFF << 24 | 0xFF0000, 0xFF << 24 | 0x00FF00, 0xFF << 24 | 0x0000FF, 0xFF << 24 | 0xFFFFFF], 'tolerance' => 2],
        ];
    }

    public static function path(string $file): string
    {
        return __DIR__."/fixtures/{$file}";
    }

    /**
     * @return list<SamplePoint>
     */
    public static function samples(string $file): array
    {
        $colours = self::files()[$file]['colours'];
        $results = [];

        foreach ([[8, 8], [24, 8], [8, 24], [24, 24]] as $i => [$x, $y]) {
            $results[] = new SamplePoint($x, $y, $colours[$i]);
        }

        return $results;
    }

    /**
     * Checks a decoded fixture's size and its four centres.
     *
     * @param Closure(int $address, int $bytes, int $offset): string $read
     * @return list<string> what failed, empty when it passed
     */
    public static function check(string $file, DecodedImage $image, Closure $read): array
    {
        $failures = [];

        if ($image->width() !== 32 || $image->height() !== 32) {
            $failures[] = "[{$file}] is {$image->width()} x {$image->height()}, not 32 x 32";
        } else {
            $failures = self::checkPoints($file, $image->memory(), $read);
        }

        return $failures;
    }

    /**
     * Draws a decoded fixture once through a painter, into a clear 32 x 32 target, and checks the
     * painted centres: drawn over nothing, each is the image's own pixel.
     *
     * @param Closure(int $bytes): int $allocate
     * @param Closure(int $address, int $bytes, int $offset): string $read
     * @param Closure(int $address): void $free
     * @return list<string> what failed, empty when it passed
     */
    public static function drawCheck(
        string $file,
        DecodedImage $image,
        PaintingBridge $bridge,
        Closure $allocate,
        Closure $read,
        Closure $free,
    ): array {
        $painter = $bridge->painter("image:{$file}");
        $target = $allocate(32 * 4 * 32);
        $memory = new PixelMemory($target, 32 * 4);

        $buffer = new CommandBuffer();
        $buffer->drawImage($image, new Rect(0, 0, 32, 32), new Rect(0, 0, 32, 32), 1.0, ImageFilter::NEAREST);
        $buffer->finish();

        try {
            if (is_null($painter) || !$painter->prepare(new SurfaceGeometry(32, 32), PixelFormat::ARGB8888, $memory)) {
                $failures = ["[{$file}] painter did not prepare"];
            } elseif (!$painter->render($buffer)) {
                $failures = ["[{$file}] painter did not render"];
            } else {
                $failures = self::checkPoints($file, $memory, $read);
            }
        } finally {
            $painter?->release();
            $free($target);
        }

        return $failures;
    }

    /**
     * @param Closure(int $address, int $bytes, int $offset): string $read
     * @return list<string>
     */
    private static function checkPoints(string $file, PixelMemory $memory, Closure $read): array
    {
        $failures = [];
        $tolerance = self::files()[$file]['tolerance'];

        foreach (self::samples($file) as $point) {
            $actual = unpack('V', $read($memory->address, 4, $point->y * $memory->pitch + $point->x * 4))[1];

            if (!$point->matches($actual, false, $tolerance)) {
                $failures[] = sprintf(
                    '[%s] at %d,%d is 0x%08X, not 0x%08X',
                    $file,
                    $point->x,
                    $point->y,
                    $actual,
                    $point->expected_argb,
                );
            }
        }

        return $failures;
    }
}
