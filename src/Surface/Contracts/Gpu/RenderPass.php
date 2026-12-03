<?php

namespace Surface\Contracts\Gpu;

use InvalidArgumentException;

/**
 * A pass that draws into the targets its PassSpec names. +Y of clip space is up, a target's first row is its top, and
 * the texture coordinate (0, 0) is the first texel of the first row, in a texture uploaded or drawn into alike.
 */
interface RenderPass
{
    /** @throws GpuException When the pipeline is for a pass of another shape: color format, sample count or stencil. */
    public function pipeline(Pipeline $pipeline): void;

    public function viewport(float $x, float $y, float $width, float $height): void;

    /** The scissor, in pixels from the first row's first pixel; the part outside the target is cut off. */
    public function scissor(int $x, int $y, int $width, int $height): void;

    /**
     * The value the pipeline's stencil compares with and may write, 0 to 255.
     *
     * @throws InvalidArgumentException When the reference is outside 0 to 255.
     */
    public function stencilReference(int $reference): void;

    /** The vertex buffer read at $slot of the pipeline's vertex layout. */
    public function vertices(int $slot, Buffer $buffer, int $offset = 0): void;

    public function indices(Buffer $buffer, IndexFormat $format, int $offset = 0): void;

    /** The texture, with its sampler, at the numbered texture slot of $stage. */
    public function textures(ShaderStage $stage, int $slot, Texture $texture, Sampler $sampler): void;

    /** The values of the numbered uniform block of $stage, packed by the engine. */
    public function uniforms(ShaderStage $stage, int $slot, string $values): void;

    public function draw(int $vertices, int $instances = 1, int $firstVertex = 0): void;

    public function drawIndexed(int $indices, int $instances = 1, int $firstIndex = 0): void;

    public function end(): void;
}
