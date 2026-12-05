<?php

namespace Surface\Contracts\Typography;

use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;

/** Finds where a line may end in a text, by the Unicode line breaking algorithm. */
interface LineBreaker
{
    /**
     * Writes one byte for each byte of the UTF-8 text into memory the typesetter made, and answers the byte values
     * it wrote for "may" and "must".
     */
    public function breaks(string $text, string $language, BreakMemory $into): BreakValues;
}
