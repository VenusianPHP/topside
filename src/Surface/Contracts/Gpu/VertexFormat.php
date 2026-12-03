<?php

namespace Surface\Contracts\Gpu;

/** The type of one vertex attribute. */
enum VertexFormat
{
    case FLOAT;
    case FLOAT2;
    case FLOAT3;
    case FLOAT4;
    case UBYTE4_NORMALIZED;
}
