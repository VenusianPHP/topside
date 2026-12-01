<?php

namespace Surface\Contracts\Graphics;

use RuntimeException;
use Throwable;

/**
 * A recording or a tree that cannot be what was written: save() and restore() that do not pair, an opacity or a
 * transform out of range, a node that cannot go where it is added, an outline the recorder did not make.
 */
class GraphicsException extends RuntimeException
{
    /** The refusal, by every recorder, of an outline it did not make: for a painter's calls and a group's clip. */
    public static function foreignOutline(): self
    {
        return new self('An outline belongs to the recorder that made it; this one did not come from this recorder. Take one from path().');
    }

    /** The refusal, by every recorder, of a segment added to a copy of a path that it keeps. */
    public static function recordedPath(): self
    {
        return new self('A recorded path does not change.');
    }

    /** The refusal, by every recorder, of a product of transforms that is not finite. */
    public static function transformsNotFinite(?Throwable $previous = null): self
    {
        return new self('A product of transforms is not finite.', previous: $previous);
    }
}
