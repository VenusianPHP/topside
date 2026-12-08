<?php

namespace Surface\Contracts\Typography;

/** Which neighbor a place in a text belongs to: the character before it or the one after it. */
enum CaretAffinity: string
{
    case UPSTREAM = 'upstream';
    case DOWNSTREAM = 'downstream';
}
