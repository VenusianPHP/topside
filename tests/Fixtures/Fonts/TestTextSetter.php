<?php

namespace Venusian\Topside\Tests\Fixtures\Fonts;

use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Fonts\OpensFonts;
use Surface\Contracts\Fonts\TextSettingDriver;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A text setting driver that sets nothing in a library: each line it is asked for is the text, font
 * and size it was given, each font it opens is a file it was given, and it keeps every call, so a
 * test can tell what was asked of it.
 */
class TestTextSetter implements TextSettingDriver, OpensFonts
{
    /** @var array<int, array{text: string, font: FontSource, size: float, width?: float, align?: \Surface\Contracts\Toolkits\UI\TextAlign}> */
    public array $calls = [];

    /** @var array<int, string> each open and close asked of it, as "open:file" or "close:file" */
    public array $opens = [];

    /** @var array<int, string> files this library refuses to open */
    public array $refused = [];

    public function line(string $text, FontSource $font, float $size): ?SetLine
    {
        $this->calls[] = ['text' => $text, 'font' => $font, 'size' => $size];

        return new TestSetLine($text, $font, $size);
    }

    public function open(FontSource $font): bool
    {
        $this->opens[] = "open:{$font->file}";

        return !in_array($font->file, $this->refused, true);
    }

    public function close(FontSource $font): void
    {
        $this->opens[] = "close:{$font->file}";
    }
}
