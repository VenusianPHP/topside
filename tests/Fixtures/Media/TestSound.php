<?php

namespace Venusian\Topside\Tests\Fixtures\Media;

use Surface\Contracts\Media\Sound;
use Surface\Contracts\Media\Voice;

class TestSound implements Sound
{
    public function __construct(
        private readonly TestSoundEngine $engine,
    ) {}

    public function play(float $volume = 1.0, bool $loop = false): ?Voice
    {
        return $this->engine->voices[] = new TestVoice($this->engine->turns_a_voice);
    }

    public function duration(): ?float
    {
        return 0.5;
    }

    public function release(): void {}
}
