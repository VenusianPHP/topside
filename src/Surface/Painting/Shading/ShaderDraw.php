<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\Shading\StencilMode;
use Surface\Contracts\Painting\Shading\BlendFactor;
use Surface\Contracts\Painting\Shading\VertexLayout;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\Spread;

/**
 * One draw a shader painter's package makes, into the target of the pass that is open.
 *
 * The data is either a mesh the package uploaded, or bytes in the draw's layout that the package
 * takes for this draw alone. With $strip, $count corners of a triangle strip are drawn for each
 * instance; otherwise $count records from $first are drawn as a list of triangles.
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
    ) {}
}
