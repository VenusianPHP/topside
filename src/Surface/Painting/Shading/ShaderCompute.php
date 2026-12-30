<?php

namespace Surface\Painting\Shading;

use Surface\Contracts\Painting\Shading\BufferUse;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\ImageFilter;

/**
 * One run of a compute shader, as a shader painter's package makes it.
 */
final readonly class ShaderCompute
{
    /**
     * @param mixed $program what the package's compileCompute() answered
     * @param array{0: int, 1: int, 2: int} $groups how many groups run along x, y and z
     * @param string $values the shader's block of values, as bytes, at binding 0
     * @param array<int, array{0: mixed, 1: BufferUse}> $buffers by binding: what makeComputeBuffer() answered
     * @param array<int, array{0: mixed, 1: ImageFilter, 2: Spread}> $textures by binding, as a draw's are
     */
    public function __construct(
        public mixed $program,
        public array $groups,
        public string $values,
        public array $buffers,
        public array $textures,
    ) {}
}
