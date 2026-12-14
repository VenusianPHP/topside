<?php

namespace Surface\Contracts\Toolkits\UI;

use Surface\NutsAndBolts\Color;

final readonly class TextRun
{
    public function __construct(
        public string $text,
        public bool $bold = false,
        public ?Color $color = null,
    ) {}

    public static function make(string $text, bool $bold = false, Color|string|null $color = null): self
    {
        $parsed = is_null($color) ? null : Color::parse($color);

        return new self($text, $bold, $parsed);
    }
}
