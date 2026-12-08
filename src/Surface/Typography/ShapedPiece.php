<?php

namespace Surface\Typography;

use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\TextDirection;

/** One range of a paragraph shaped with one face at one size in one direction: what a stretch is cut into where fonts and faces change. */
readonly class ShapedPiece
{
    public function __construct(
        public ShapedRun $run,
        public FontFace $face,
        public float $size,
        public TextDirection $direction,
    ) {}

    public function from(): int
    {
        return $this->run->from();
    }

    public function to(): int
    {
        return $this->run->to();
    }
}
