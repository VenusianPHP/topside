<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\FontShaper;
use Surface\Typography\Shapers\FontShaperDriver;

/** 'blank': the shaper that writes no memory. */
class BlankShaperDriver extends FontShaperDriver
{
    public function __construct(public readonly BlankShaper $shaper = new BlankShaper()) {}

    public function driver(): string
    {
        return 'blank';
    }

    public function shaper(): FontShaper
    {
        return $this->shaper;
    }
}
