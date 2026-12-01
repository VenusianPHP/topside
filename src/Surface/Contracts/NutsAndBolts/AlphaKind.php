<?php

namespace Surface\Contracts\NutsAndBolts;

/** What a pixel's color holds of its alpha, in a format that has an alpha. */
enum AlphaKind: string
{
    case STRAIGHT = 'straight';
    case PREMULTIPLIED = 'premultiplied';
}
