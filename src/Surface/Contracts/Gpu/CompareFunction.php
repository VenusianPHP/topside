<?php

namespace Surface\Contracts\Gpu;

/** How a value is compared with the stored one. */
enum CompareFunction
{
    case NEVER;
    case LESS;
    case EQUAL;
    case LESS_OR_EQUAL;
    case GREATER;
    case NOT_EQUAL;
    case GREATER_OR_EQUAL;
    case ALWAYS;
}
