<?php

namespace Surface\Gpu;

use InvalidArgumentException;
use Surface\Contracts\Gpu\Shader;
use Surface\Contracts\Gpu\PrimitiveKind;
use Surface\Contracts\Gpu\TextureFormat;

/**
 * A pipeline wanted: its two shaders, its vertex layout and the color format it draws into, all four stated; then its
 * blend or none, its stencil or none, whether it writes color, how its vertices make triangles, and its sample count.
 * A pipeline whose shader reads no vertex buffer states new VertexLayout(). It has no depth test,
 * no depth write and no culling.
 */
readonly class PipelineSpec
{
    /** @throws InvalidArgumentException When the color format is not a color format, or the sample count is below 1. */
    public function __construct(
        public Shader $vertex,
        public Shader $fragment,
        public VertexLayout $layout,
        public TextureFormat $format,
        public ?BlendSpec $blend = null,
        public ?StencilSpec $stencil = null,
        public bool $writesColor = true,
        public PrimitiveKind $primitive = PrimitiveKind::TRIANGLE_LIST,
        public int $samples = 1,
    ) {
        if ($format === TextureFormat::DEPTH_STENCIL) {
            throw new InvalidArgumentException('A pipeline draws into a color format, not DEPTH_STENCIL.');
        }
        if ($samples < 1) {
            throw new InvalidArgumentException("A pipeline has 1 sample or more, got {$samples}.");
        }
    }
}
