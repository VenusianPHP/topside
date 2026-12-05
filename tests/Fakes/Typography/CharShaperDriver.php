<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\FontShaper;
use Surface\Typography\Shapers\FontShaperDriver;

/** 'chars': the shaper that writes one glyph for each character. */
class CharShaperDriver extends FontShaperDriver
{
    public function __construct(public readonly CharShaper $shaper) {}

    public function driver(): string
    {
        return 'chars';
    }

    public function shaper(): FontShaper
    {
        return $this->shaper;
    }
}
