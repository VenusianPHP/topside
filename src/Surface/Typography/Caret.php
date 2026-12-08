<?php

namespace Surface\Typography;

use Surface\Contracts\Typography\TextDirection;

/** Where a caret is drawn, in drawing units from the text's top-left, y down. */
readonly class Caret
{
    /**
     * @param float $top its line's
     * @param float $height its line's
     * @param TextDirection $direction that of the run it belongs to, or its paragraph's on a line with no characters
     */
    public function __construct(
        public float $x,
        public float $top,
        public float $height,
        public TextDirection $direction,
    ) {}
}
