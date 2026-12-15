<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKMedia as MediaContract;

/**
 * Base class for a widget that plays sound or video.
 *
 * bootstrapNative() makes the widget and its player with nothing open. The source is opened after it, so
 * a player that is missing, or a source that cannot be opened, is told through failed() like any other
 * failure. What the player tells in answer to a play, a pause or a seek is posted too.
 */
abstract class TKMedia extends TKPrimitive implements MediaContract
{
    protected bool $playing = false;

    /** Whether the source could not be opened or played. */
    protected bool $failed = false;

    protected bool $controls = false;

    protected float $volume = 1.0;

    protected bool $muted = false;

    protected bool $loop = false;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        protected ?string $source = null,
    ) {
        parent::__construct($name, $kit, $parent);

        if (!is_null($source)) {
            $this->applySource($source);
        }
    }

    abstract protected function applySource(?string $source): void;

    abstract protected function applyPlay(): void;

    abstract protected function applyPause(): void;

    abstract protected function applySeek(float $seconds): void;

    abstract protected function applyControls(bool $controls): void;

    abstract protected function applyVolume(float $volume): void;

    abstract protected function applyMuted(bool $muted): void;

    abstract protected function applyLoop(bool $loop): void;

    /** The mail that it began playing. */
    abstract protected function playingMail(): object;

    abstract protected function pausedMail(): object;

    abstract protected function endedMail(): object;

    abstract protected function failedMail(string $error): object;

    public function source(): ?string
    {
        return $this->source;
    }

    public function setSource(?string $source): static
    {
        $this->guardLive();

        if ($this->source !== $source) {
            $this->source = $source;
            $this->playing = false;
            $this->failed = false;
            $this->applySource($source);
        }

        return $this;
    }

    public function play(): static
    {
        $this->guardLive();

        if (!is_null($this->source) && !$this->failed) {
            $this->playing = true;
            $this->applyPlay();
        }

        return $this;
    }

    public function pause(): static
    {
        $this->guardLive();

        if (!is_null($this->source)) {
            $this->playing = false;
            $this->applyPause();
        }

        return $this;
    }

    public function isPlaying(): bool
    {
        return $this->playing;
    }

    public function setControls(bool $controls): static
    {
        $this->guardLive();

        if ($this->controls !== $controls) {
            $this->controls = $controls;
            $this->quietly(fn () => $this->applyControls($controls));
        }

        return $this;
    }

    public function controls(): bool
    {
        return $this->controls;
    }

    public function seek(float $seconds): static
    {
        $this->guardLive();

        if (!is_null($this->source)) {
            $this->applySeek(max(0.0, $seconds));
        }

        return $this;
    }

    public function setVolume(float $volume): static
    {
        $this->guardLive();
        $volume = max(0.0, min(1.0, $volume));

        if ($this->volume !== $volume) {
            $this->volume = $volume;
            $this->quietly(fn () => $this->applyVolume($volume));
        }

        return $this;
    }

    public function volume(): float
    {
        return $this->volume;
    }

    public function setMuted(bool $muted): static
    {
        $this->guardLive();

        if ($this->muted !== $muted) {
            $this->muted = $muted;
            $this->quietly(fn () => $this->applyMuted($muted));
        }

        return $this;
    }

    public function isMuted(): bool
    {
        return $this->muted;
    }

    public function setLoop(bool $loop): static
    {
        $this->guardLive();

        if ($this->loop !== $loop) {
            $this->loop = $loop;
            $this->quietly(fn () => $this->applyLoop($loop));
        }

        return $this;
    }

    public function isLooping(): bool
    {
        return $this->loop;
    }

    protected function startedPlaying(): void
    {
        $this->playing = true;
        $this->post($this->playingMail());
    }

    protected function paused(): void
    {
        $this->playing = false;
        $this->post($this->pausedMail());
    }

    protected function ended(): void
    {
        $this->playing = false;
        $this->post($this->endedMail());
    }

    protected function failed(string $error): void
    {
        $this->playing = false;
        $this->failed = true;
        $this->post($this->failedMail($error));
    }
}
