<?php

namespace Surface\Contracts\Typography;

/** The direction a stretch of text is read in. */
enum TextDirection: string
{
    case LEFT_TO_RIGHT = 'ltr';
    case RIGHT_TO_LEFT = 'rtl';
}
