<?php

namespace Venusian\Topside\Tests\Fixtures\Drawing;

use Surface\Drawing\PathBuilder;
use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Source;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ColorStop;
use Surface\Contracts\Drawing\Commands\StrokeCap;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Drawing\Commands\StrokeJoin;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;
use Surface\Contracts\Drawing\Commands\DrawingCommands;
use Surface\Contracts\Drawing\Commands\RecordedCommands;

class CommandBufferFixtures
{
    public static function image(int $width = 64, int $height = 32, int $address = 0x1000): Image
    {
        return new readonly class($width, $height, $address) implements Image
        {
            public function __construct(
                private int $width,
                private int $height,
                private int $address,
            ) {}

            public function width(): int
            {
                return $this->width;
            }

            public function height(): int
            {
                return $this->height;
            }

            public function format(): PixelFormat
            {
                return PixelFormat::ARGB8888;
            }

            public function memory(): PixelMemory
            {
                return new PixelMemory($this->address, $this->width * 4);
            }
        };
    }

    public static function glyphRun(Path $outline, int $count = 5): GlyphRun
    {
        return new readonly class($outline, $count) implements GlyphRun
        {
            public function __construct(
                private Path $outline,
                private int $count,
            ) {}

            public function count(): int
            {
                return $this->count;
            }

            public function glyphs(): int
            {
                return 0x2000;
            }

            public function glyphStride(): int
            {
                return 4;
            }

            public function positions(): int
            {
                return 0x3000;
            }

            public function positionStride(): int
            {
                return 16;
            }

            public function placement(): int
            {
                return 0;
            }

            public function size(): float
            {
                return 14.0;
            }

            public function font(): FontSource
            {
                return new FontSource('/fonts/sans.ttf', 0, ['wght' => 500.0]);
            }

            public function library(): ?string
            {
                return null;
            }

            public function text(): ?string
            {
                return null;
            }

            public function outline(): Path
            {
                return $this->outline;
            }
        };
    }

    public static function recorder(): object
    {
        return new class implements DrawingCommands
        {
            /** @var list<array{0: string, 1: list<mixed>}> */
            public array $calls = [];

            public function paint(int|Source $source, BlendMode $blend = BlendMode::NORMAL): void
            {
                $this->calls[] = ['paint', [$source, $blend]];
            }

            public function fillRect(
                float $x,
                float $y,
                float $width,
                float $height,
                int|Source $source,
                BlendMode $blend = BlendMode::NORMAL,
            ): void {
                $this->calls[] = ['fillRect', [$x, $y, $width, $height, $source, $blend]];
            }

            public function fill(
                Path $path,
                int|Source $source,
                FillRule $rule = FillRule::NON_ZERO,
                BlendMode $blend = BlendMode::NORMAL,
            ): void {
                $this->calls[] = ['fill', [$path, $source, $rule, $blend]];
            }

            public function stroke(
                Path $path,
                Stroke $stroke,
                int|Source $source,
                BlendMode $blend = BlendMode::NORMAL,
            ): void {
                $this->calls[] = ['stroke', [$path, $stroke, $source, $blend]];
            }

            public function glyphs(
                GlyphRun $run,
                float $x,
                float $y,
                int|Source $source,
                BlendMode $blend = BlendMode::NORMAL,
            ): void {
                $this->calls[] = ['glyphs', [$run, $x, $y, $source, $blend]];
            }

            public function drawImage(
                Image $image,
                Rect $from,
                Rect $onto,
                float $opacity = 1.0,
                ImageFilter $filter = ImageFilter::BILINEAR,
                BlendMode $blend = BlendMode::NORMAL,
            ): void {
                $this->calls[] = ['drawImage', [$image, $from, $onto, $opacity, $filter, $blend]];
            }

            public function mask(
                Image $mask,
                float $x,
                float $y,
                int|Source $source,
                BlendMode $blend = BlendMode::NORMAL,
            ): void {
                $this->calls[] = ['mask', [$mask, $x, $y, $source, $blend]];
            }

            public function drawBuffer(RecordedCommands $buffer): void
            {
                $this->calls[] = ['drawBuffer', [$buffer]];
            }

            public function save(): void
            {
                $this->calls[] = ['save', []];
            }

            public function restore(): void
            {
                $this->calls[] = ['restore', []];
            }

            public function transform(Matrix $matrix): void
            {
                $this->calls[] = ['transform', [$matrix]];
            }

            public function clipRect(float $x, float $y, float $width, float $height): void
            {
                $this->calls[] = ['clipRect', [$x, $y, $width, $height]];
            }

            public function clipPath(Path $path, FillRule $rule = FillRule::NON_ZERO): void
            {
                $this->calls[] = ['clipPath', [$path, $rule]];
            }

            public function beginLayer(float $opacity = 1.0, BlendMode $blend = BlendMode::NORMAL): void
            {
                $this->calls[] = ['beginLayer', [$opacity, $blend]];
            }

            public function endLayer(): void
            {
                $this->calls[] = ['endLayer', []];
            }
        };
    }

    /**
     * @return array<string, object>
     */
    public static function recordEveryCommand(CommandBuffer $buffer): array
    {
        $path = (new PathBuilder())->rect(0.0, 0.0, 50.0, 25.0)->path();
        $stroke = new Stroke(2.5, StrokeCap::ROUND, StrokeJoin::BEVEL, 4.0, [4.0, 2.0], 1.0);
        $image = self::image();
        $mask = self::image(16, 16, 0x4000);
        $run = self::glyphRun($path);
        $gradient = new LinearGradient(0.0, 0.0, 100.0, 0.0, [
            new ColorStop(0.0, 0xFF << 24),
            new ColorStop(1.0, 0xFF << 24 | 0xFFFFFF),
        ], Spread::REFLECT);
        $radial = new RadialGradient(10.0, 10.0, 20.0, 8.0, 8.0, 2.0, [
            new ColorStop(0.0, 0xFF << 24 | 0xFF0000),
            new ColorStop(1.0, 0x000000FF),
        ], Spread::REPEAT);
        $pattern = new ImagePattern($image, Matrix::identity(), Spread::REPEAT, ImageFilter::NEAREST);
        $child = new CommandBuffer();
        $child->fillRect(1.0, 2.0, 3.0, 4.0, 0xFF << 24 | 0x112233);
        $child->finish();

        $buffer->paint(0xFF << 24 | 0xFFFFFF, BlendMode::NORMAL);
        $buffer->save();
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 10.0, 20.0));
        $buffer->clipRect(0.0, 0.0, 200.0, 100.0);
        $buffer->clipPath($path, FillRule::EVEN_ODD);
        $buffer->fillRect(5.0, 6.0, 30.0, 40.0, $gradient, BlendMode::MULTIPLY);
        $buffer->fill($path, $radial, FillRule::EVEN_ODD, BlendMode::SCREEN);
        $buffer->stroke($path, $stroke, $pattern, BlendMode::OVERLAY);
        $buffer->glyphs($run, 12.0, 24.0, 0xFF << 24 | 0x334455, BlendMode::DARKEN);
        $buffer->drawImage($image, new Rect(0.0, 0.0, 32.0, 16.0), new Rect(10.0, 10.0, 64.0, 32.0), 0.75, ImageFilter::NEAREST, BlendMode::LIGHTEN);
        $buffer->mask($mask, 3.0, 4.0, 0xFF << 24 | 0x00FF00, BlendMode::ADD);
        $buffer->beginLayer(0.5, BlendMode::DIFFERENCE);
        $buffer->drawBuffer($child);
        $buffer->endLayer();
        $buffer->restore();

        return [
            'path' => $path,
            'stroke' => $stroke,
            'image' => $image,
            'mask' => $mask,
            'run' => $run,
            'gradient' => $gradient,
            'radial' => $radial,
            'pattern' => $pattern,
            'child' => $child,
        ];
    }
}
