<?php

namespace Surface\Typography\Orderers;

use LetterOrdered;
use Surface\Contracts\Typography\OrderedText;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TextOrderer;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Drivers\C\CMemory;

/** 'c': a paragraph's directions and scripts by ext-letters' LetterOrdered, worked out in one native call. */
class CTextOrderer implements TextOrderer
{
    /** @throws TypographyException When the text is not UTF-8, or the extension has no memory to order it in. */
    public function order(string $text, TextDirection $paragraph): OrderedText
    {
        LineRange::text($text);

        return new COrderedText($text, CMemory::ask(
            static fn (): LetterOrdered => new LetterOrdered($text, $paragraph === TextDirection::RIGHT_TO_LEFT),
        ));
    }
}
