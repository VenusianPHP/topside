<?php

namespace Surface\Gpu;

use Surface\Contracts\Gpu\SamplerFilter;
use Surface\Contracts\Gpu\SamplerAddress;

/** How a texture is read: the filter when it is shrunk and when it is enlarged, and the address mode across and down. */
readonly class SamplerSpec
{
    public function __construct(
        public SamplerFilter $shrunk = SamplerFilter::LINEAR,
        public SamplerFilter $enlarged = SamplerFilter::LINEAR,
        public SamplerAddress $across = SamplerAddress::CLAMP_TO_EDGE,
        public SamplerAddress $down = SamplerAddress::CLAMP_TO_EDGE,
    ) {}
}
