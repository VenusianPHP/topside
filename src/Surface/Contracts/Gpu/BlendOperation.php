<?php

namespace Surface\Contracts\Gpu;

/** How the source and the destination are combined. */
enum BlendOperation
{
    case ADD;
    case SUBTRACT;
    case REVERSE_SUBTRACT;
    case MIN;
    case MAX;
}
