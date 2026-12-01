<?php

namespace Surface\Graphics\Drivers\PHP;

use FFI;

/**
 * The path memory of one php recorder: the block its paths take room in now. A block that was left behind lives as
 * long as a path or an owner holds it.
 */
final class PHPBlocks
{
    private readonly FFI $ffi;

    public PHPBlock $current;

    /** @param int $size How many kinds a block takes, and how many numbers; a path that needs more gets a larger one. */
    public function __construct(public readonly int $size)
    {
        $this->ffi = FFI::cdef();
        $this->current = new PHPBlock($this, $this->ffi, $size);
    }

    /** The block with room after what is written for $numbers more numbers: the current one, or a new one. */
    public function room(int $numbers): PHPBlock
    {
        if ($this->current->usedNumbers + $numbers > $this->current->size) {
            $this->current->release();
            // A path longer than a block gets one with as much room again, so that it is not moved at every segment.
            $this->current = new PHPBlock($this, $this->ffi, $numbers > $this->size ? 2 * $numbers : $this->size);
        }

        return $this->current;
    }
}
