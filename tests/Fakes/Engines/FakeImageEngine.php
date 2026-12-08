<?php

namespace Venusian\Topside\Tests\Fakes\Engines;

use Surface\Contracts\Engines\ImageEngine;
use Surface\Contracts\Engines\ImageCapability;

/** The fake driver as an engine that draws images: yes to IMAGES alone. It draws no glyph runs. */
class FakeImageEngine extends FakeEngine implements ImageEngine
{
    public function supportsImages(ImageCapability $capability): bool
    {
        return $capability === ImageCapability::IMAGES;
    }
}
