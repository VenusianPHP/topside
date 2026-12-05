<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\LineBreaker;
use Surface\Typography\Breakers\LineBreakerDriver;

/** 'space': the fake line breaker that breaks after a space. */
class SpaceLineBreakerDriver extends LineBreakerDriver
{
    public function __construct(public readonly SpaceLineBreaker $breaker = new SpaceLineBreaker()) {}

    public function driver(): string
    {
        return 'space';
    }

    public function breaker(): LineBreaker
    {
        return $this->breaker;
    }
}
