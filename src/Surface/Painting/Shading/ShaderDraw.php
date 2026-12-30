<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\Shading\Winding;
use Surface\Contracts\Painting\Shading\CullMode;
use Surface\Contracts\Painting\Shading\StencilMode;
use Surface\Contracts\Painting\Shading\IndexFormat;
use Surface\Contracts\Painting\Shading\DepthCompare;
use Surface\Contracts\Painting\Shading\BlendFactor;
use Surface\Contracts\Painting\Shading\VertexLayout;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\Spread;

/**
 * One draw a shader painter's package makes, into the target of the pass that is open.
 *
 * The data is either a mesh the package uploaded, or bytes in the draw's layout that the package
 * takes for this draw alone. With $strip, $count corners of a triangle strip are drawn for each
 * instance; otherwise $count records from $first are drawn as a list of triangles. With $indices,
 * $count of them from $first are drawn as a list of triangles, each naming a record of the mesh.
 *
 * $depth, $writes_depth, $cull and $front are read by a package that says it takes a draw's state.
 * Their defaults are a draw as every draw was before: no depth test, no depth written, no triangle
 * left out.
 */
final readonly class ShaderDraw
{
    /**
     * @param mixed $program what the package's compileShader() answered
     * @param VertexLayout|null $layout how the data is read; null when a strip is drawn with no data
     * @param mixed $mesh what the package's makeMesh() answered, or null
     * @param string $vertices bytes in $layout, read when there is no mesh
     * @param string $values the shader's block of values, as bytes
     * @param array<int, array{0: mixed, 1: ImageFilter, 2: Spread}> $textures by binding: a texture, an
     *        image's texture or an offscreen target, how it is filtered, and how it is read past its edge
     * @param bool $writes_color false while only the stencil is written
     * @param Rect|null $scissor in whole pixels of the pass's target; null draws everywhere
     * @param Winding $front the order a front-facing triangle's corners run in, in the picture as it is
     *        shown; the package turns it for a library that sees the picture turned over
     * @param mixed $indices what the package's makeIndices() answered, or null
     * @param array<int, mixed> $buffers by the binding both stages read each at: what the package's
     *        makeComputeBuffer() answered. Always empty for a package that does not compute
     */
    public function __construct(
        public mixed $program,
        public ?VertexLayout $layout,
        public mixed $mesh,
        public string $vertices,
        public int $first,
        public int $count,
        public int $instances,
        public bool $strip,
        public string $values,
        public array $textures,
        public BlendFactor $color_source,
        public BlendFactor $color_target,
        public BlendFactor $alpha_source,
        public BlendFactor $alpha_target,
        public bool $writes_color,
        public StencilMode $stencil,
        public ?Rect $scissor,
        public DepthCompare $depth = DepthCompare::ALWAYS,
        public bool $writes_depth = false,
        public CullMode $cull = CullMode::NONE,
        public Winding $front = Winding::COUNTER_CLOCKWISE,
        public mixed $indices = null,
        public ?IndexFormat $index_format = null,
        public array $buffers = [],
    ) {}
}
