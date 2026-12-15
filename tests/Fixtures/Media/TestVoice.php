<?php

namespace Venusian\Topside\Tests\Fixtures\Media;

use Surface\Contracts\Media\Voice;

class TestVoice implements Voice
{
    /**
     * @param int $left the turns it still plays
     */
    public function __construct(
        public int $left,
    ) {}

    public function stop(): void
    {
        $this->left = 0;
    }

    public function pause(): void {}

    public function resume(): void {}

    public function setVolume(float $volume): void {}

    public function playing(): bool
    {
        return $this->left > 0;
    }
}
