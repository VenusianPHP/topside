<?php

namespace Surface\Typography\Drivers\PHP;

/** Outline point tag bits matching ext-letters and FreeType. */
enum PHPOutlineTag: int
{
    case QUADRATIC = 0;
    case ON = 1;
    case CUBIC = 2;
    case MASK = 3;
}
