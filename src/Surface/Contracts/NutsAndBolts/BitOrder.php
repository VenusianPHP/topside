<?php

namespace Surface\Contracts\NutsAndBolts;

/** The order in which pixel bits are packed within a byte. */
enum BitOrder: int
{
    case MSB_FIRST = 0;

    case LSB_FIRST = 1;
}
