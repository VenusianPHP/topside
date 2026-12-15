<?php

namespace Venusian\Topside\Tests\Fixtures\Media;

use Surface\Contracts\Media\PlaysMedia;
use Surface\Contracts\Media\VideoFrame;
use Surface\Contracts\Media\MediaStatus;
use Surface\Contracts\Drawing\PixelMemory;

/**
 * A player with no library: a source opens at its first turn and has three pictures, one a turn. The
 * source 'missing.mp4' fails as it opens.
 */
class TestMediaPlayer implements PlaysMedia
{
    public MediaStatus $status = MediaStatus::EMPTY;

    public bool $closed = false;

    public bool $loop = false;

    public float $volume = 1.0;

    /** @var list<int> the pictures whose memory was given back */
    public array $given_back = [];

    private int $picture = 0;

    private int $answered = 0;

    private bool $missing = false;

    public function open(string $source): bool
    {
        $this->missing = $source === 'missing.mp4';
        $this->status = MediaStatus::OPENING;
        $this->closed = false;
        $this->picture = $this->answered = 0;

        return true;
    }

    public function close(): void
    {
        $this->closed = true;
        $this->status = MediaStatus::EMPTY;
    }

    public function play(): void
    {
        $this->status = MediaStatus::PLAYING;
    }

    public function pause(): void
    {
        $this->status = MediaStatus::PAUSED;
    }

    public function seek(float $seconds): void
    {
        $this->picture = (int) $seconds;
        $this->status = ($this->status === MediaStatus::ENDED) ? MediaStatus::PAUSED : $this->status;
    }

    public function setVolume(float $volume): void
    {
        $this->volume = $volume;
    }

    public function setMuted(bool $muted): void {}

    public function setLoop(bool $loop): void
    {
        $this->loop = $loop;
    }

    public function turn(): void
    {
        if ($this->status === MediaStatus::OPENING) {
            $this->status = $this->missing ? MediaStatus::FAILED : MediaStatus::READY;
        } elseif ($this->status === MediaStatus::PLAYING) {
            if ($this->picture < 3) {
                $this->picture++;
            } elseif ($this->loop) {
                $this->picture = 1;
            } else {
                $this->status = MediaStatus::ENDED;
            }
        }
    }

    public function status(): MediaStatus
    {
        return $this->status;
    }

    public function error(): ?string
    {
        return $this->missing ? 'No such file.' : null;
    }

    public function position(): float
    {
        return (float) $this->picture;
    }

    public function duration(): ?float
    {
        return 3.0;
    }

    public function size(): ?array
    {
        return [64, 48];
    }

    public function frame(): ?VideoFrame
    {
        $results = null;

        if ($this->picture !== $this->answered) {
            $number = $this->answered = $this->picture;
            $results = new VideoFrame(64, 48, new PixelMemory(0x1000 * $number, 256), (float) $number, function () use ($number): void {
                $this->given_back[] = $number;
            });
        }

        return $results;
    }
}
