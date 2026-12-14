<?php

namespace Surface\Painting\Concerns;

use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\BlendMode;

/**
 * Maintains the transform and clip stack in PHP for libraries that attach transforms and clips
 * directly to each drawn item instead of keeping an internal state stack.
 */
trait TracksDrawingState
{
    /**
     * @var list<array{
     *     transform: Matrix,
     *     clip_rects: list<Rect>,
     *     clip_paths: list<array{path: mixed, rule: FillRule, transform: Matrix}>,
     *     is_layer: bool,
     *     layer_opacity: float,
     *     layer_blend: BlendMode,
     * }>
     */
    protected array $drawing_state_stack = [];

    protected function resetDrawingState(Matrix $base, ?Rect $initial_clip = null): void
    {
        $this->drawing_state_stack = [[
            'transform' => $base,
            'clip_rects' => is_null($initial_clip) ? [] : [$initial_clip],
            'clip_paths' => [],
            'is_layer' => false,
            'layer_opacity' => 1.0,
            'layer_blend' => BlendMode::NORMAL,
        ]];
    }

    protected function pushDrawingState(): void
    {
        $top = $this->currentDrawingState();

        $this->drawing_state_stack[] = [
            'transform' => $top['transform'],
            'clip_rects' => $top['clip_rects'],
            'clip_paths' => $top['clip_paths'],
            'is_layer' => false,
            'layer_opacity' => 1.0,
            'layer_blend' => BlendMode::NORMAL,
        ];
    }

    protected function popDrawingState(): void
    {
        if (count($this->drawing_state_stack) > 1) {
            array_pop($this->drawing_state_stack);
        }
    }

    protected function pushLayerDrawingState(float $opacity, BlendMode $blend): void
    {
        $top = $this->currentDrawingState();

        $this->drawing_state_stack[] = [
            'transform' => $top['transform'],
            'clip_rects' => $top['clip_rects'],
            'clip_paths' => $top['clip_paths'],
            'is_layer' => true,
            'layer_opacity' => $opacity,
            'layer_blend' => $blend,
        ];
    }

    /**
     * @return array{opacity: float, blend: BlendMode}|null
     */
    protected function popLayerDrawingState(): ?array
    {
        if (count($this->drawing_state_stack) <= 1) {
            return null;
        }

        $top = array_pop($this->drawing_state_stack);

        if (!$top['is_layer']) {
            return null;
        }

        return [
            'opacity' => $top['layer_opacity'],
            'blend' => $top['layer_blend'],
        ];
    }

    protected function concatDrawingTransform(Matrix $matrix): void
    {
        $index = count($this->drawing_state_stack) - 1;
        $current = $this->drawing_state_stack[$index]['transform'];

        $this->drawing_state_stack[$index]['transform'] = $this->multiplyMatrices($current, $matrix);
    }

    protected function pushDrawingClipRect(float $x, float $y, float $width, float $height): void
    {
        $index = count($this->drawing_state_stack) - 1;
        $mapped = $this->mapRect(new Rect($x, $y, $width, $height), $this->currentTransform());

        $this->drawing_state_stack[$index]['clip_rects'][] = $mapped;
    }

    protected function pushDrawingClipPath(mixed $path, FillRule $rule): void
    {
        $index = count($this->drawing_state_stack) - 1;

        $this->drawing_state_stack[$index]['clip_paths'][] = [
            'path' => $path,
            'rule' => $rule,
            'transform' => $this->currentTransform(),
        ];
    }

    public function currentTransform(): Matrix
    {
        return $this->currentDrawingState()['transform'];
    }

    /**
     * @return list<Rect>
     */
    public function currentClipRects(): array
    {
        return $this->currentDrawingState()['clip_rects'];
    }

    /**
     * @return list<array{path: mixed, rule: FillRule, transform: Matrix}>
     */
    public function currentClipPaths(): array
    {
        return $this->currentDrawingState()['clip_paths'];
    }

    /**
     * The intersection of the target bounds and all active clip rectangles, in pixels.
     */
    public function currentClipBounds(SurfaceGeometry $geometry): Rect
    {
        $x0 = 0.0;
        $y0 = 0.0;
        $x1 = (float) $geometry->width;
        $y1 = (float) $geometry->height;

        foreach ($this->currentClipRects() as $rect) {
            $x0 = max($x0, $rect->x);
            $y0 = max($y0, $rect->y);
            $x1 = min($x1, $rect->x + $rect->width);
            $y1 = min($y1, $rect->y + $rect->height);
        }

        if ($x1 <= $x0 || $y1 <= $y0) {
            return new Rect($x0, $y0, 0.0, 0.0);
        }

        return new Rect($x0, $y0, $x1 - $x0, $y1 - $y0);
    }

    public function drawingStateDepth(): int
    {
        return count($this->drawing_state_stack);
    }

    protected function multiplyMatrices(Matrix $left, Matrix $right): Matrix
    {
        return new Matrix(
            $left->xx * $right->xx + $left->xy * $right->yx,
            $left->yx * $right->xx + $left->yy * $right->yx,
            $left->xx * $right->xy + $left->xy * $right->yy,
            $left->yx * $right->xy + $left->yy * $right->yy,
            $left->xx * $right->x0 + $left->xy * $right->y0 + $left->x0,
            $left->yx * $right->x0 + $left->yy * $right->y0 + $left->y0,
        );
    }

    /**
     * @return array{
     *     transform: Matrix,
     *     clip_rects: list<Rect>,
     *     clip_paths: list<array{path: mixed, rule: FillRule, transform: Matrix}>,
     *     is_layer: bool,
     *     layer_opacity: float,
     *     layer_blend: BlendMode,
     * }
     */
    protected function currentDrawingState(): array
    {
        return $this->drawing_state_stack[count($this->drawing_state_stack) - 1];
    }
}
