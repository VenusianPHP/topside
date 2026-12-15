<?php

namespace Surface\Muxing;

use Surface\Contracts\Muxing\PixelConverter;
use Surface\Contracts\Muxing\PixelConversion;

/**
 * A driver and the one of its conversions a route uses.
 */
final readonly class MuxingStep
{
    public function __construct(
        public string $driver,
        public PixelConverter $converter,
        public PixelConversion $conversion,
    ) {}
}
