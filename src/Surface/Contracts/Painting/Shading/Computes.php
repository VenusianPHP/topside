<?php

namespace Surface\Contracts\Painting\Shading;

use Voyager\Contracts\IOPools\Promise;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\MemorySpan;

/**
 * Implemented by painters whose library runs a shader for its numbers, with no picture. It is asked
 * where the painter runs, by a drawer, in a frame or outside one. What is asked is run in the order
 * it was asked, among the frames around it.
 *
 * Every refusal is logged once for each reason.
 */
interface Computes
{
    /**
     * A buffer of that many bytes, filled from $from when it is given, and otherwise holding nothing
     * in particular. A span is read from its address by the painter's library, and is the caller's
     * again once this returns. It is kept for as long as the caller holds it, and until the painter
     * is released. Null for a size below one, for more bytes than the library holds in one buffer,
     * and for bytes that are not exactly that many.
     */
    public function buffer(int $bytes, string|MemorySpan|null $from = null): ?Buffer;

    /**
     * Writes over part of a buffer, from its byte $first on. Offsets and lengths are whole 32-bit
     * words, as every library writes them.
     *
     * @return bool false for a buffer of another painter, and for bytes that are not whole words or
     *              run past the end
     */
    public function write(Buffer $buffer, string|MemorySpan $from, int $first = 0): bool;

    /**
     * Runs a loaded shader that has a COMPUTE stage over $x by $y by $z groups. In a frame the pass
     * that is open is ended, and the next draw opens it again as it was.
     *
     * @param string $values the shader's block of values, at binding 0, packed as the shader lays it out
     * @param array<int, Buffer|BufferBinding> $buffers by the binding the shader has each at, from 1
     * @param array<int, Image|Texture|TextureBinding> $textures by the binding the shader reads each at
     * @return bool false for a shader that is not loaded or does not compute, a count of groups below
     *              one or past what the library reports it runs, and a buffer or texture of another painter
     */
    public function compute(
        string $shader,
        int $x,
        int $y = 1,
        int $z = 1,
        string $values = '',
        array $buffers = [],
        array $textures = [],
    ): bool;

    /**
     * Copies a buffer out to memory the painter lends, once everything asked before it is done. The
     * bytes stay there until the buffer is read back again, or is let go, or the painter is released.
     * A painting side has no event loop: the promise looks at the library when it is asked whether it
     * settled, and wait() waits there for the library.
     *
     * @return Promise<MemorySpan|null> where the bytes are; null, with the reason logged, in a frame,
     *                                  for a buffer of another painter, and when the library failed
     */
    public function reading(Buffer $buffer): Promise;
}
