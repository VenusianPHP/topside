<?php

namespace Venusian\Topside\Tests\Fixtures\Fonts;

use Surface\Fonts\FontLoader;
use Surface\Fonts\LoadedFont;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A font loading driver that opens nothing: each face it loads is a handle number, and it keeps
 * every call, so a test can tell what was opened and closed.
 */
class TestFontLoader extends FontLoader
{
    public bool $available = true;

    /** @var array<int, string> faces this library refuses, as "file#face" */
    public array $refused = [];

    /** @var array<int, string> */
    public array $calls = [];

    public int $handles = 0;

    public function bringOnline(): bool
    {
        $this->calls[] = 'bringOnline';

        return $this->available && $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        $results = !$this->fontsLoaded();

        if ($results) {
            $this->occupy(false);
        } else {
            $this->logFailure('Test font library refused to go offline: a font is still open.');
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

    protected function factoryFont(FontSource $source): ?LoadedFont
    {
        return new TestLoadedFont($source, $this);
    }
}
