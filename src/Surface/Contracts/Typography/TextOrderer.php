<?php

namespace Surface\Contracts\Typography;

/** Works out a paragraph's directions and scripts once, for its lines to be ordered after they are fitted. */
interface TextOrderer
{
    /** The paragraph's levels and script runs, held in what it answers. */
    public function order(string $text, TextDirection $paragraph): OrderedText;
}
