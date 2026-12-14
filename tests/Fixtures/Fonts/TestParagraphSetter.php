<?php

namespace Venusian\Topside\Tests\Fixtures\Fonts;

use Surface\Contracts\Fonts\SetParagraph;
use Surface\Contracts\Fonts\SetsParagraphs;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A text setting driver whose library wraps text: each paragraph it is asked for is the text, font,
 * size, width and alignment it was given, and it keeps every call beside the lines it was asked for.
 */
class TestParagraphSetter extends TestTextSetter implements SetsParagraphs
{
    public function paragraph(string $text, FontSource $font, float $size, float $width, TextAlign $align = TextAlign::LEFT): ?SetParagraph
    {
        $this->calls[] = ['text' => $text, 'font' => $font, 'size' => $size, 'width' => $width, 'align' => $align];

        return new TestSetParagraph($text, $font, $size, $width, $align);
    }
}
