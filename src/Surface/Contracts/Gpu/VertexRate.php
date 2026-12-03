<?php

namespace Surface\Contracts\Gpu;

/** Whether a vertex buffer is read once for each vertex or once for each instance. */
enum VertexRate
{
    case VERTEX;
    case INSTANCE;
}
