<?php

namespace Surface\Contracts\NutsAndBolts;

/** Which byte of a pixel word comes first in memory: the least significant or the most significant. */
enum Endianness: int
{
    case LSB = 0;

    case MSB = 1;
}
