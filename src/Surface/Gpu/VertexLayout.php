<?php

namespace Surface\Gpu;

use InvalidArgumentException;

/** The vertex buffers a pipeline reads and the attributes it reads from them. */
readonly class VertexLayout
{
    /** @var list<VertexBuffer> */
    public array $buffers;

    /** @var list<VertexAttribute> */
    public array $attributes;

    /**
     * @param list<VertexBuffer> $buffers
     * @param list<VertexAttribute> $attributes
     *
     * @throws InvalidArgumentException When an entry is of the wrong class, an attribute reads a buffer the layout does
     *                                  not have, or two attributes share a location.
     */
    public function __construct(array $buffers = [], array $attributes = [])
    {
        foreach ($buffers as $buffer) {
            if (! $buffer instanceof VertexBuffer) {
                throw new InvalidArgumentException('A layout\'s buffers are VertexBuffer, got '.get_debug_type($buffer).'.');
            }
        }
        $locations = [];
        foreach ($attributes as $attribute) {
            if (! $attribute instanceof VertexAttribute) {
                throw new InvalidArgumentException('A layout\'s attributes are VertexAttribute, got '.get_debug_type($attribute).'.');
            }
            if ($attribute->buffer >= count($buffers)) {
                throw new InvalidArgumentException("The attribute at location {$attribute->location} reads buffer {$attribute->buffer}; the layout has ".count($buffers).'.');
            }
            if (isset($locations[$attribute->location])) {
                throw new InvalidArgumentException("Two attributes are at location {$attribute->location}.");
            }
            $locations[$attribute->location] = true;
        }
        $this->buffers = array_values($buffers);
        $this->attributes = array_values($attributes);
    }
}
