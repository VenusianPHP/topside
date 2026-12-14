<?php

namespace Venusian\Topside\Tests\Fixtures\Fonts;

use Surface\Fonts\LoadedFont;

class TestLoadedFont extends LoadedFont
{
    protected function open(): mixed
    {
        /** @var TestFontLoader $loader */
        $loader = $this->loader;
        $face = "{$this->source->file}#{$this->source->face_index}";
        $results = null;

        if (!in_array($face, $loader->refused, true)) {
            $results = ++$loader->handles;
            $loader->calls[] = "open:{$face}";
        }

        return $results;
    }

    protected function close(): void
    {
        /** @var TestFontLoader $loader */
        $loader = $this->loader;
        $loader->calls[] = "close:{$this->native}";
    }
}
