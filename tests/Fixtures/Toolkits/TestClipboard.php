<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use Surface\Contracts\Toolkits\Clipboard;

class TestClipboard implements Clipboard
{
    /** @var list<string> each text it was given, taken or not */
    public array $written = [];

    public int $reads = 0;

    public bool $takesText = true;

    public function __construct(
        public ?string $text = null,
    ) {}

    public function writeText(string $text): bool
    {
        $this->written[] = $text;

        if ($this->takesText) {
            $this->text = $text;
        }

        return $this->takesText;
    }

    public function readText(): ?string
    {
        $this->reads++;

        return $this->text;
    }
}
