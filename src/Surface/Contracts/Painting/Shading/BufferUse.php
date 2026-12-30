<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * What a compute shader does with a buffer it is run with.
 */
enum BufferUse: string
{
    /** The shader reads it, and leaves it as it was. */
    case READ = 'read';

    /** The shader writes it, and may read it too. */
    case WRITE = 'write';
}
