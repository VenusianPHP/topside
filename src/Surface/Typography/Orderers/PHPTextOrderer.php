<?php

namespace Surface\Typography\Orderers;

use Surface\Contracts\Typography\OrderedText;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TextOrderer;
use Surface\Contracts\Typography\TypographyException;

/** 'php': a paragraph's directions and scripts by UAX #9 and its script runs, worked out in PHP. */
class PHPTextOrderer implements TextOrderer
{
    /** @throws TypographyException When the text is not UTF-8. */
    public function order(string $text, TextDirection $paragraph): OrderedText
    {
        LineRange::text($text);

        return new PHPOrderedText($text, $paragraph === TextDirection::RIGHT_TO_LEFT ? 1 : 0);
    }
}
