<?php

namespace Venusian\Topside\Tests\Fixtures\Painting\Shading;

use Surface\Painting\Shading\ShaderDraw;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\MemorySpan;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\VertexLayout;
use Surface\Contracts\Painting\Shading\DataFormat;
use Surface\Contracts\Painting\Shading\IndexFormat;
use Surface\Contracts\Painting\Shading\TargetShape;
use Surface\Contracts\Painting\Shading\PresentSync;

/**
 * The hooks of a test painter's package, which calls no graphics language: each keeps what it was
 * handed, and answers a made-up object or number nothing reads through.
 */
trait KeepsHooks
{
    /** @var list<array<string, mixed>> */
    public array $calls = [];

    public bool $y_down = false;

    public bool $bottom_up = false;

    public bool $fail_target = false;

    /** whether it reads a draw's depth, cull and winding, as a package that wrote that hook does */
    public bool $takes_state = false;

    public bool $depth_from_zero = true;

    /** whether its library makes index data, uploads from a span, and writes over what it holds */
    public bool $makes_indices = false;

    public bool $uploads_spans = false;

    public bool $writes_buffers = false;

    /** The most elements a side its library holds as data: zero for a library that reads none. */
    public int $data_side = 0;

    /** The limits its library reports for a target of a caller's shape: zero for a library that makes none. */
    public array $target_limits = ['side' => 0, 'colors' => 0];

    /** @var list<PresentSync> the ways its library has of showing a frame on a surface, beside synced */
    public array $syncs = [];

    /** Whether its library resolves a whole frame straight onto the surface it is prepared on. */
    public bool $finishes_on_surface = false;

    /** Whether its library fails to make a target of a shape the base let through. */
    public bool $fail_shaped = false;

    /** @var list<string> */
    public array $refused = [];

    private int $made = 0;

    /**
     * @return list<array<string, mixed>>
     */
    public function hooks(string $hook): array
    {
        return array_values(array_filter($this->calls, fn (array $call) => $call['hook'] === $hook));
    }

    /**
     * @return list<ShaderDraw>
     */
    public function draws(): array
    {
        return array_map(fn (array $call) => $call['draw'], $this->hooks('drawMesh'));
    }

    protected function language(): string
    {
        return 'test-language';
    }

    protected function clipSpaceYDown(): bool
    {
        return $this->y_down;
    }

    protected function rendersBottomUp(): bool
    {
        return $this->bottom_up;
    }

    protected function compileShader(ShaderSource $vertex, ShaderSource $fragment): mixed
    {
        $this->calls[] = ['hook' => 'compileShader', 'vertex' => $vertex, 'fragment' => $fragment];
        $refused = array_any($this->refused, fn (string $word) => str_contains($vertex->code.$fragment->code, $word));

        return $refused ? null : (object) ['program' => $vertex->code];
    }

    protected function compileCompute(ShaderSource $source): mixed
    {
        $this->calls[] = ['hook' => 'compileCompute', 'source' => $source];

        return (object) ['program' => $source->code];
    }

    protected function freeShader(mixed $program): void
    {
        $this->calls[] = ['hook' => 'freeShader', 'program' => $program];
    }

    protected function makeTarget(int $width, int $height, ?NativeHandle $handle, ?string $api): mixed
    {
        $this->calls[] = ['hook' => 'makeTarget', 'width' => $width, 'height' => $height, 'handle' => $handle, 'api' => $api];

        return $this->fail_target ? null : (object) ['target' => 'frame', 'id' => ++$this->made, 'width' => $width, 'height' => $height];
    }

    protected function forgetHandle(): void
    {
        $this->calls[] = ['hook' => 'forgetHandle'];
    }

    protected function freeFrameTarget(mixed $target): void
    {
        $this->calls[] = ['hook' => 'freeFrameTarget', 'target' => $target];
    }

    protected function makeOffscreen(int $width, int $height): mixed
    {
        $this->calls[] = ['hook' => 'makeOffscreen', 'width' => $width, 'height' => $height];

        return (object) ['target' => 'offscreen', 'id' => ++$this->made, 'width' => $width, 'height' => $height];
    }

    protected function freeOffscreen(mixed $target): void
    {
        $this->calls[] = ['hook' => 'freeOffscreen', 'target' => $target];
    }

    protected function makeTexture(Image $image): mixed
    {
        $this->calls[] = ['hook' => 'makeTexture', 'image' => $image];

        return (object) ['texture' => ++$this->made];
    }

    protected function freeTexture(mixed $texture): void
    {
        $this->calls[] = ['hook' => 'freeTexture', 'texture' => $texture];
    }

    protected function makeMesh(string $data, VertexLayout $layout): mixed
    {
        $this->calls[] = ['hook' => 'makeMesh', 'data' => $data, 'layout' => $layout];

        return (object) ['mesh' => ++$this->made];
    }

    protected function freeMesh(mixed $mesh): void
    {
        $this->calls[] = ['hook' => 'freeMesh', 'mesh' => $mesh];
    }

    protected function takesDrawState(): bool
    {
        return $this->takes_state;
    }

    protected function clipSpaceDepthFromZero(): bool
    {
        return $this->depth_from_zero;
    }

    protected function makeMeshFrom(MemorySpan $data, VertexLayout $layout): mixed
    {
        $this->calls[] = ['hook' => 'makeMeshFrom', 'data' => $data, 'layout' => $layout];

        return $this->uploads_spans ? (object) ['mesh' => ++$this->made] : null;
    }

    protected function makeIndices(string|MemorySpan $data, IndexFormat $format): mixed
    {
        $this->calls[] = ['hook' => 'makeIndices', 'data' => $data, 'format' => $format];

        return $this->makes_indices ? (object) ['indices' => ++$this->made] : null;
    }

    protected function freeIndices(mixed $indices): void
    {
        $this->calls[] = ['hook' => 'freeIndices', 'indices' => $indices];
    }

    protected function dataSide(): int
    {
        return $this->data_side;
    }

    protected function makeData(string|MemorySpan $bytes, DataFormat $format, int $width, int $height): mixed
    {
        $this->calls[] = ['hook' => 'makeData', 'bytes' => $bytes, 'format' => $format, 'width' => $width, 'height' => $height];

        return (object) ['data' => ++$this->made];
    }

    protected function writeData(mixed $native, string|MemorySpan $bytes, DataFormat $format, int $width, int $row, int $rows): bool
    {
        $this->calls[] = ['hook' => 'writeData', 'native' => $native, 'bytes' => $bytes, 'format' => $format, 'width' => $width, 'row' => $row, 'rows' => $rows];

        return $this->writes_buffers;
    }

    protected function freeData(mixed $native): void
    {
        $this->calls[] = ['hook' => 'freeData', 'native' => $native];
    }

    protected function writeMesh(mixed $mesh, string|MemorySpan $data, int $offset): bool
    {
        $this->calls[] = ['hook' => 'writeMesh', 'mesh' => $mesh, 'data' => $data, 'offset' => $offset];

        return $this->writes_buffers;
    }

    protected function writeIndices(mixed $indices, string|MemorySpan $data, int $offset): bool
    {
        $this->calls[] = ['hook' => 'writeIndices', 'indices' => $indices, 'data' => $data, 'offset' => $offset];

        return $this->writes_buffers;
    }

    protected function targetLimits(): array
    {
        return $this->target_limits;
    }

    protected function makeShapedTarget(TargetShape $shape): mixed
    {
        $this->calls[] = ['hook' => 'makeShapedTarget', 'shape' => $shape];

        return $this->fail_shaped ? null : (object) ['target' => 'shaped', 'id' => ++$this->made, 'shape' => $shape];
    }

    protected function freeShapedTarget(mixed $target): void
    {
        $this->calls[] = ['hook' => 'freeShapedTarget', 'target' => $target];
    }

    protected function shapedTargetColor(mixed $target, int $index): mixed
    {
        return (object) ['texture' => 'color', 'of' => $target->id, 'index' => $index];
    }

    protected function shapedTargetDepth(mixed $target): mixed
    {
        return (object) ['texture' => 'depth', 'of' => $target->id];
    }

    protected function makeMemory(int $width, int $height): ?PixelMemory
    {
        $this->calls[] = ['hook' => 'makeMemory', 'width' => $width, 'height' => $height];

        return new PixelMemory(0x40000 + ($this->made++ * 0x1000), $width * 4);
    }

    protected function freeMemory(PixelMemory $memory): void
    {
        $this->calls[] = ['hook' => 'freeMemory', 'memory' => $memory];
    }

    protected function beginPass(mixed $target, array $clear): bool
    {
        $this->calls[] = ['hook' => 'beginPass', 'target' => $target, 'clear' => $clear, 'ends_on_surface' => $this->endsOnSurface()];

        return true;
    }

    protected function endPass(): void
    {
        $this->calls[] = ['hook' => 'endPass'];
    }

    protected function drawMesh(ShaderDraw $draw): void
    {
        $this->calls[] = ['hook' => 'drawMesh', 'draw' => $draw];
    }

    protected function copyTarget(mixed $from, mixed $into, array $areas): void
    {
        $this->calls[] = ['hook' => 'copyTarget', 'from' => $from, 'into' => $into, 'areas' => $areas];
    }

    protected function applySync(PresentSync $sync): bool
    {
        $this->calls[] = ['hook' => 'applySync', 'sync' => $sync];

        return ($sync === PresentSync::SYNCED) || in_array($sync, $this->syncs, true);
    }

    protected function finishOnSurface(mixed $target): bool
    {
        $this->calls[] = ['hook' => 'finishOnSurface', 'target' => $target];

        return $this->finishes_on_surface;
    }

    protected function show(mixed $target): bool
    {
        $this->calls[] = ['hook' => 'show', 'target' => $target];

        return true;
    }

    protected function readInto(mixed $target, PixelMemory $memory, array $areas): bool
    {
        $this->calls[] = ['hook' => 'readInto', 'target' => $target, 'memory' => $memory, 'areas' => $areas];

        return true;
    }
}
