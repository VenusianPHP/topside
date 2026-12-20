<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * How packed data is read by a vertex shader: its attributes, the bytes from one record to the next,
 * and whether a record is read for each vertex or for each instance.
 */
final readonly class VertexLayout
{
    /** @var list<VertexAttribute> */
    public array $attributes;

    public function __construct(
        public int $stride,
        public VertexStep $step,
        VertexAttribute ...$attributes,
    ) {
        $this->attributes = array_values($attributes);
    }

    /**
     * Whether every attribute lies inside a record.
     */
    public function fits(): bool
    {
        return ($this->stride > 0) && array_all(
            $this->attributes,
            fn (VertexAttribute $attribute) => ($attribute->offset >= 0)
                && (($attribute->offset + $attribute->format->bytes()) <= $this->stride),
        );
    }
}
