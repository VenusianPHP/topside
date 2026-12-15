<?php

namespace Surface\Media;

use Closure;
use Surface\Contracts\Media\PlaysMedia;
use Surface\Contracts\Media\VideoFrame;
use Surface\Contracts\Media\MediaPlayer;
use Surface\Contracts\Media\MediaStatus;
use Surface\Contracts\Media\Mail\MediaEnded;
use Surface\Contracts\Media\Mail\MediaReady;
use Surface\Contracts\Media\Mail\MediaFailed;
use Surface\Contracts\Media\Mail\MediaPaused;
use Surface\Contracts\Media\Mail\MediaPlaying;

/**
 * One player, which asks its library each turn what it is doing and posts mail when that changed. An
 * application that lets go of it stops it.
 */
class Player implements MediaPlayer
{
    private MediaStatus $status = MediaStatus::EMPTY;

    private ?string $source = null;

    private ?string $error = null;

    /** Whether it was asked to play a source that is still opening. */
    private bool $awaited = false;

    /**
     * @param Closure(object): void $post
     * @param Closure(): void $asked tells that this player was asked for something, so it is turned
     */
    public function __construct(
        private readonly PlaysMedia $driver,
        private readonly Closure $post,
        private readonly Closure $asked,
    ) {}

    public function open(string $source): bool
    {
        $this->close();
        $this->source = $source;

        $results = $this->driver->open($source);

        if ($results) {
            $this->status = MediaStatus::OPENING;
            ($this->asked)();
        } else {
            $this->fail();
        }

        return $results;
    }

    public function close(): static
    {
        if (!is_null($this->source)) {
            $this->driver->close();
        }

        $this->status = MediaStatus::EMPTY;
        $this->source = null;
        $this->error = null;
        $this->awaited = false;

        return $this;
    }

    public function play(): static
    {
        if ($this->status === MediaStatus::OPENING) {
            $this->awaited = true;
        } elseif ($this->loaded()) {
            if ($this->status === MediaStatus::ENDED) {
                $this->driver->seek(0.0);
            }

            $this->driver->play();
            $this->check();
            ($this->asked)();
        }

        return $this;
    }

    public function pause(): static
    {
        $this->awaited = false;

        if ($this->status === MediaStatus::PLAYING) {
            $this->driver->pause();
            $this->check();
        }

        return $this;
    }

    public function seek(float $seconds): static
    {
        if ($this->loaded()) {
            $this->driver->seek(max(0.0, $seconds));
            $this->check();
        }

        return $this;
    }

    public function setVolume(float $volume): static
    {
        $this->driver->setVolume(max(0.0, min(1.0, $volume)));

        return $this;
    }

    public function setMuted(bool $muted): static
    {
        $this->driver->setMuted($muted);

        return $this;
    }

    public function setLoop(bool $loop): static
    {
        $this->driver->setLoop($loop);

        return $this;
    }

    public function source(): ?string
    {
        return $this->source;
    }

    public function status(): MediaStatus
    {
        return $this->status;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function position(): float
    {
        return $this->loaded() ? $this->driver->position() : 0.0;
    }

    public function duration(): ?float
    {
        return $this->loaded() ? $this->driver->duration() : null;
    }

    public function size(): ?array
    {
        return $this->loaded() ? $this->driver->size() : null;
    }

    public function frame(): ?VideoFrame
    {
        return $this->loaded() ? $this->driver->frame() : null;
    }

    /**
     * Whether it has a source that has not failed, and so is turned.
     */
    public function turns(): bool
    {
        return $this->loaded() || ($this->status === MediaStatus::OPENING);
    }

    public function turn(): void
    {
        $this->driver->turn();
        $this->check();

        if ($this->awaited && $this->loaded()) {
            $this->awaited = false;
            $this->play();
        }
    }

    /**
     * Whether the source is open and can be asked about.
     */
    private function loaded(): bool
    {
        return match ($this->status) {
            MediaStatus::EMPTY, MediaStatus::OPENING, MediaStatus::FAILED => false,
            default => true,
        };
    }

    /**
     * Posts what the library is doing now, when it is not what it was doing at the last look.
     */
    private function check(): void
    {
        $now = $this->driver->status();

        if ($now === MediaStatus::FAILED) {
            $this->fail();
        } elseif ($now !== $this->status) {
            $this->status = $now;

            $mail = match ($now) {
                MediaStatus::READY => new MediaReady($this),
                MediaStatus::PLAYING => new MediaPlaying($this),
                MediaStatus::PAUSED => new MediaPaused($this),
                MediaStatus::ENDED => new MediaEnded($this),
                default => null,
            };

            if ($mail) {
                ($this->post)($mail);
            }
        }
    }

    private function fail(): void
    {
        $this->status = MediaStatus::FAILED;
        $this->awaited = false;
        $this->error = $this->driver->error() ?? "[{$this->source}] could not be played.";
        ($this->post)(new MediaFailed($this, $this->error));
    }

    public function __destruct()
    {
        $this->close();
    }
}
