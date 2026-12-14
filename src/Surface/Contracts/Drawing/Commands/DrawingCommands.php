<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * Drawing operations shared across all receivers: command buffers record them, painters draw them,
 * and dumps format them as text.
 */
interface DrawingCommands
{
    public function paint(int|Source $source, BlendMode $blend = BlendMode::NORMAL): void;

    public function fillRect(
        float $x,
        float $y,
        float $width,
        float $height,
        int|Source $source,
        BlendMode $blend = BlendMode::NORMAL,
    ): void;

    public function fill(
        Path $path,
        int|Source $source,
        FillRule $rule = FillRule::NON_ZERO,
        BlendMode $blend = BlendMode::NORMAL,
    ): void;

    public function stroke(
        Path $path,
        Stroke $stroke,
        int|Source $source,
        BlendMode $blend = BlendMode::NORMAL,
    ): void;

    public function glyphs(
        GlyphRun $run,
        float $x,
        float $y,
        int|Source $source,
        BlendMode $blend = BlendMode::NORMAL,
    ): void;

    public function drawImage(
        Image $image,
        Rect $from,
        Rect $onto,
        float $opacity = 1.0,
        ImageFilter $filter = ImageFilter::BILINEAR,
        BlendMode $blend = BlendMode::NORMAL,
    ): void;

    public function mask(
        Image $mask,
        float $x,
        float $y,
        int|Source $source,
        BlendMode $blend = BlendMode::NORMAL,
    ): void;

    public function drawBuffer(RecordedCommands $buffer): void;

    public function save(): void;

    public function restore(): void;

    public function transform(Matrix $matrix): void;

    public function clipRect(float $x, float $y, float $width, float $height): void;

    public function clipPath(Path $path, FillRule $rule = FillRule::NON_ZERO): void;

    public function beginLayer(float $opacity = 1.0, BlendMode $blend = BlendMode::NORMAL): void;

    public function endLayer(): void;
}
