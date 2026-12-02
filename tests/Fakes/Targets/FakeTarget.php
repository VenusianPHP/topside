<?php

namespace Venusian\Topside\Tests\Fakes\Targets;

use Surface\Contracts\Targets\Target;
use Surface\Engines\FrameResponse;
use Surface\Engines\OffscreenSurface;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\DrawingSurface;

/** A target that shows nothing. It records each frame it is told to present. */
class FakeTarget implements Target
{
    /** @var list<FrameResponse> each response it was told to present, in order */
    public array $presented = [];

    /** @param list<FormatSpec> $formats the formats its surface says are wanted */
    public function __construct(
        public int $width = 4,
        public int $height = 3,
        public float $scale = 1.0,
        public array $formats = [],
    ) {}

    public function surface(): DrawingSurface
    {
        return new OffscreenSurface($this->width, $this->height, $this->scale, $this->formats);
    }

    public function present(FrameResponse $response): void
    {
        $this->presented[] = $response;
    }
}
