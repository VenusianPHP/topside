<?php

namespace Surface\Typography;

use Surface\Contracts\Typography\CaretAffinity;

/** A place in a typeset text: where a caret may stand, and which neighbor it belongs to. */
readonly class TextPosition
{
    /**
     * @param int $offset a byte of the text; the place is before it
     * @param bool $inside whether the point asked about was within the text's lines and a line's runs
     */
    public function __construct(
        public int $offset,
        public CaretAffinity $affinity,
        public bool $inside,
    ) {}
}
