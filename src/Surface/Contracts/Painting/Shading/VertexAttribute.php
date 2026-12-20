<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * One input of a vertex shader and where it lies in a record.
 */
final readonly class VertexAttribute
{
    /**
     * @param int $location the input's location in the shader
     * @param int $offset bytes from the start of a record
     */
    public function __construct(
        public int $location,
        public VertexFormat $format,
        public int $offset,
    ) {}
}
