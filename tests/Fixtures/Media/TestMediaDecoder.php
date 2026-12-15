<?php

namespace Venusian\Topside\Tests\Fixtures\Media;

use Surface\Contracts\Media\MediaInfo;
use Surface\Contracts\Media\SoundFormat;
use Surface\Contracts\Media\DecodesMedia;
use Surface\Contracts\Drawing\PixelMemory;

/**
 * A decoder with no library, for a source one second long: a picture every quarter, and ten pieces of
 * sound. It writes to no memory. The source 'missing.mp4' cannot be read.
 */
class TestMediaDecoder implements DecodesMedia
{
    /** @var list<float> the time of each run of sound that was written */
    public array $sounded = [];

    private ?SoundFormat $sound = null;

    private int $picture = -1;

    private int $piece = -1;

    private int $written = 0;

    private ?string $error = null;

    public function leavesThread(): bool
    {
        return false;
    }

    public function open(string $source, ?SoundFormat $sound): ?MediaInfo
    {
        $this->sound = $sound;
        $this->error = ($source === 'missing.mp4') ? 'No such file.' : null;

        return $this->error ? null : new MediaInfo(1.0, 64, 48, true);
    }

    public function nextPicture(): bool
    {
        return ++$this->picture < 4;
    }

    public function pictureTime(): float
    {
        return $this->picture * 0.25;
    }

    public function writePicture(PixelMemory $into): bool
    {
        return true;
    }

    public function nextSound(): bool
    {
        $this->written = 0;

        return ++$this->piece < 10;
    }

    public function soundTime(): float
    {
        return $this->piece * 0.1 + $this->written / $this->sound->rate;
    }

    public function writeSound(int $address, int $room, bool $silent): int
    {
        $this->sounded[] = round($this->soundTime(), 3);
        $results = min($room, intdiv($this->sound->rate, 10) - $this->written);
        $this->written += $results;

        return $results;
    }

    public function seek(float $seconds): bool
    {
        // It can only be decoded from the start, as from the last key frame.
        $this->picture = $this->piece = -1;

        return true;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function close(): void {}
}
