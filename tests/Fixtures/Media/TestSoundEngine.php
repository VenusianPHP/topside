<?php

namespace Venusian\Topside\Tests\Fixtures\Media;

use Surface\Contracts\Media\Sound;
use Surface\Contracts\Media\PlaysSounds;

/**
 * A sound engine with no library: a voice lasts the turns it is given. It loads any file but 'missing.wav'.
 */
class TestSoundEngine implements PlaysSounds
{
    /** @var list<string> */
    public array $loaded = [];

    /** @var list<TestVoice> */
    public array $voices = [];

    public int $turns_a_voice = 2;

    public bool $released = false;

    public function load(string $file, bool $stream = false): ?Sound
    {
        $results = null;

        if ($file !== 'missing.wav') {
            $this->loaded[] = $file;
            $results = new TestSound($this);
        }

        return $results;
    }

    public function setVolume(float $volume): void {}

    public function turn(): void
    {
        foreach ($this->voices as $voice) {
            $voice->left--;
        }

        $this->voices = array_values(array_filter($this->voices, fn (TestVoice $voice) => $voice->playing()));
    }

    public function playing(): bool
    {
        return $this->voices !== [];
    }

    public function release(): void
    {
        $this->voices = [];
        $this->released = true;
    }
}
