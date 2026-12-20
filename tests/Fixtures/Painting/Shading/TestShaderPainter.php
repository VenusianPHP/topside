<?php

namespace Venusian\Topside\Tests\Fixtures\Painting\Shading;

use Surface\Painting\Shading\ShaderDraw;
use Surface\Painting\Shading\ShaderPainter;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\VertexLayout;

/**
 * A shader painter that calls no graphics language: every hook keeps what it was handed, and answers
 * a made-up object or number nothing reads through. A shader whose code names a refused word does not
 * compile.
 */
class TestShaderPainter extends ShaderPainter
{
    /** @var list<array<string, mixed>> */
    public array $calls = [];

    public bool $y_down = false;

    public bool $bottom_up = false;

    public bool $fail_target = false;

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

    protected function freeShader(mixed $program): void
    {
        $this->calls[] = ['hook' => 'freeShader', 'program' => $program];
    }

    protected function makeTarget(int $width, int $height, ?NativeHandle $handle, ?string $api): mixed
    {
        $this->calls[] = ['hook' => 'makeTarget', 'width' => $width, 'height' => $height, 'handle' => $handle, 'api' => $api];

        return $this->fail_target ? null : (object) ['target' => 'frame', 'id' => ++$this->made, 'width' => $width, 'height' => $height];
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
        $this->calls[] = ['hook' => 'beginPass', 'target' => $target, 'clear' => $clear];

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
