<?php

namespace Venusian\Topside\Tests\Fixtures\Painting;

use Surface\Painting\Painter;
use Surface\Painting\Concerns\TracksDrawingState;
use Surface\Painting\Concerns\PaintsThroughSecondTarget;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Painting\DashSupport;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ImageFilter;

/**
 * Test painter that records every call it receives without requiring any native extension.
 */
class TestPainter extends Painter
{
    use TracksDrawingState;
    use PaintsThroughSecondTarget;

    /** @var list<array<string, mixed>> */
    public array $calls = [];

    /** @var list<array<string, mixed>> */
    public array $second_target_events = [];

    public int $path_walks = 0;

    public int $targets_allocated = 0;

    public int $targets_freed = 0;

    public bool $fail_allocate = false;

    public bool $fail_begin_frame = false;

    public bool $whole_target_repaint_only = false;

    /** @var list<BlendMode> */
    public array $allowed_blend_modes = [];

    /** @var list<PixelFormat> */
    public array $allowed_formats = [PixelFormat::ARGB8888];

    public bool $rotated_rect_clips = false;

    /** @var list<Spread> */
    public array $allowed_spreads = [];

    public DashSupport $dash_support = DashSupport::NATIVE;

    private int $next_target_id = 1;

    private int $next_address = 0x10000;

    /**
     * @return list<PixelFormat>
     */
    public function formats(): array
    {
        return $this->allowed_formats;
    }

    /**
     * @return list<BlendMode>
     */
    protected function supportedBlendModes(): array
    {
        return empty($this->allowed_blend_modes) ? BlendMode::cases() : $this->allowed_blend_modes;
    }

    protected function clipsRotatedRects(): bool
    {
        return $this->rotated_rect_clips;
    }

    /**
     * @return list<Spread>
     */
    protected function gradientSpreads(): array
    {
        return empty($this->allowed_spreads) ? Spread::cases() : $this->allowed_spreads;
    }

    protected function dashes(): DashSupport
    {
        return $this->dash_support;
    }

    protected function allocateTarget(SurfaceGeometry $geometry, ?PixelMemory $into): ?PixelMemory
    {
        if ($this->fail_allocate) {
            return null;
        }

        $this->targets_allocated++;

        if (!is_null($into)) {
            return $into;
        }

        $address = $this->next_address;
        $this->next_address += 0x1000;

        return new PixelMemory($address, $geometry->width * 4);
    }

    protected function freeTarget(): void
    {
        $this->resetSecondTargets();
        $this->targets_freed++;
    }

    protected function beginFrame(Matrix $base, array $changed_points, array $changed_pixels): bool
    {
        if ($this->fail_begin_frame) {
            return false;
        }

        $this->resetDrawingState($base);
        $this->resetSecondTargets();

        $this->calls[] = [
            'op' => 'begin',
            'base' => $base,
            'changed_points' => $changed_points,
            'changed_pixels' => $changed_pixels,
        ];

        return true;
    }

    protected function endFrame(): bool
    {
        $this->calls[] = ['op' => 'end'];

        return true;
    }

    protected function resolveRepainted(SurfaceGeometry $geometry, array $changed_pixels): array
    {
        if ($this->whole_target_repaint_only) {
            return [new Rect(0.0, 0.0, (float) $geometry->width, (float) $geometry->height)];
        }

        return $changed_pixels;
    }

    protected function pathBegin(): mixed
    {
        $this->path_walks++;

        return ['verbs' => []];
    }

    protected function pathMoveTo(mixed $builder, float $x, float $y): void
    {
        $builder['verbs'][] = ['move', $x, $y];
    }

    protected function pathLineTo(mixed $builder, float $x, float $y): void
    {
        $builder['verbs'][] = ['line', $x, $y];
    }

    protected function pathCubicTo(
        mixed $builder,
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        float $x,
        float $y,
    ): void {
        $builder['verbs'][] = ['cubic', $x1, $y1, $x2, $y2, $x, $y];
    }

    protected function pathClose(mixed $builder): void
    {
        $builder['verbs'][] = ['close'];
    }

    protected function pathFinish(mixed $builder): mixed
    {
        return (object) ['walk' => $this->path_walks, 'verbs' => $builder['verbs']];
    }

    protected function drawPaint(mixed $source, BlendMode $blend): void
    {
        $this->calls[] = ['op' => 'paint', 'source' => $source, 'blend' => $blend];
    }

    protected function drawFillRect(
        float $x,
        float $y,
        float $width,
        float $height,
        mixed $source,
        BlendMode $blend,
    ): void {
        $this->calls[] = [
            'op' => 'fillRect',
            'x' => $x,
            'y' => $y,
            'width' => $width,
            'height' => $height,
            'source' => $source,
            'blend' => $blend,
        ];
    }

    protected function drawFill(mixed $path, mixed $source, FillRule $rule, BlendMode $blend): void
    {
        $this->calls[] = [
            'op' => 'fill',
            'path' => $path,
            'source' => $source,
            'rule' => $rule,
            'blend' => $blend,
        ];
    }

    protected function drawStroke(mixed $path, mixed $stroke, mixed $source, BlendMode $blend): void
    {
        $this->calls[] = [
            'op' => 'stroke',
            'path' => $path,
            'stroke' => $stroke,
            'source' => $source,
            'blend' => $blend,
        ];
    }

    protected function drawGlyphs(mixed $run, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $this->calls[] = [
            'op' => 'glyphs',
            'run' => $run,
            'x' => $x,
            'y' => $y,
            'source' => $source,
            'blend' => $blend,
        ];
    }

    protected function drawImageNative(
        mixed $image,
        Rect $from,
        Rect $onto,
        float $opacity,
        ImageFilter $filter,
        BlendMode $blend,
    ): void {
        $this->calls[] = [
            'op' => 'drawImage',
            'image' => $image,
            'from' => $from,
            'onto' => $onto,
            'opacity' => $opacity,
            'filter' => $filter,
            'blend' => $blend,
        ];
    }

    protected function drawMask(mixed $mask, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $this->calls[] = [
            'op' => 'mask',
            'mask' => $mask,
            'x' => $x,
            'y' => $y,
            'source' => $source,
            'blend' => $blend,
        ];
    }

    protected function drawSave(): void
    {
        $this->pushDrawingState();
        $this->recordSecondTargetSave();
        $this->calls[] = ['op' => 'save'];
    }

    protected function drawRestore(): void
    {
        $this->restoreSecondTargetsForSave();
        $this->popDrawingState();
        $this->calls[] = ['op' => 'restore'];
    }

    protected function drawTransform(Matrix $matrix): void
    {
        $this->concatDrawingTransform($matrix);
        $this->calls[] = ['op' => 'transform', 'matrix' => $matrix];
    }

    protected function drawClipRect(float $x, float $y, float $width, float $height): void
    {
        $this->pushDrawingClipRect($x, $y, $width, $height);
        $this->calls[] = ['op' => 'clipRect', 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height];
    }

    protected function drawClipPath(mixed $path, FillRule $rule): void
    {
        $this->pushDrawingClipPath($path, $rule);
        $this->pushPathClipTarget($this->currentClipBounds($this->geometry()), $path, $rule);
        $this->calls[] = ['op' => 'clipPath', 'path' => $path, 'rule' => $rule];
    }

    protected function drawBeginLayer(float $opacity, BlendMode $blend): void
    {
        $this->pushLayerDrawingState($opacity, $blend);
        $this->pushLayerTarget($this->currentClipBounds($this->geometry()), $opacity, $blend);
        $this->calls[] = ['op' => 'beginLayer', 'opacity' => $opacity, 'blend' => $blend];
    }

    protected function drawEndLayer(): void
    {
        $this->popLayerTarget();
        $this->popLayerDrawingState();
        $this->calls[] = ['op' => 'endLayer'];
    }

    protected function openSecondTarget(Rect $bounds): mixed
    {
        $id = $this->next_target_id++;
        $this->second_target_events[] = ['event' => 'open', 'id' => $id, 'bounds' => $bounds];

        return $id;
    }

    protected function compositeSecondTarget(
        mixed $target,
        Rect $bounds,
        float $opacity,
        BlendMode $blend,
        mixed $clip_path,
        ?FillRule $clip_rule,
    ): void {
        $this->second_target_events[] = [
            'event' => 'composite',
            'id' => $target,
            'bounds' => $bounds,
            'opacity' => $opacity,
            'blend' => $blend,
            'clip_path' => $clip_path,
            'clip_rule' => $clip_rule,
        ];
    }

    protected function closeSecondTarget(mixed $target): void
    {
        $this->second_target_events[] = ['event' => 'close', 'id' => $target];
    }
}
