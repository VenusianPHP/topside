<?php

namespace Venusian\Topside\Tests\Fixtures\Fonts;

use Surface\Fonts\FontFinder;
use Surface\Contracts\Fonts\InstalledFont;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A font finder over a list of installed families a test gives it. A name it does not hold is
 * answered with the nearest font, as a font library answers; with no nearest it answers none.
 */
class TestFontFinder extends FontFinder
{
    /** @var array<string, array{file: string, face: int, instance?: int}> */
    public array $installed = [];

    public ?string $nearest = null;

    public bool $available = true;

    /** @var array<int, string> */
    public array $calls = [];

    public function bringOnline(): bool
    {
        $this->calls[] = 'bringOnline';

        return $this->available && $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        $this->calls[] = 'takeOffline';
        $this->occupy(false);

        return true;
    }

    public function find(string $name): ?InstalledFont
    {
        $results = null;
        $this->calls[] = "find:{$name}";

        if ($this->online()) {
            $family = isset($this->installed[$name]) ? $name : $this->nearest;

            if (!is_null($family)) {
                $font = $this->installed[$family];
                $results = new InstalledFont(new FontSource($font['file'], $font['face'], [], $font['instance'] ?? 0), $family, $family !== $name);
            }
        }

        return $results;
    }

    public function reset(): void
    {
        $this->occupy(false);
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new TestFontsAPI();
    }
}
