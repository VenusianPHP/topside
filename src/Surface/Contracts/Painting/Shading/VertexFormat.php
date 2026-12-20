<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * How one attribute of a vertex layout lies in memory.
 */
enum VertexFormat: string
{
    case FLOAT = 'float';
    case FLOAT_2 = 'float2';
    case FLOAT_3 = 'float3';
    case FLOAT_4 = 'float4';

    /** four bytes a shader reads as four numbers from 0 to 1 */
    case UBYTE_4_NORMALIZED = 'ubyte4-normalized';

    /** 32 bits a shader reads as an unsigned integer */
    case UINT = 'uint';

    public function bytes(): int
    {
        return match ($this) {
            self::FLOAT, self::UBYTE_4_NORMALIZED, self::UINT => 4,
            self::FLOAT_2 => 8,
            self::FLOAT_3 => 12,
            self::FLOAT_4 => 16,
        };
    }
}
