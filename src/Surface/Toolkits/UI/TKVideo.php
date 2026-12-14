<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKVideo as VideoContract;
use Surface\Contracts\Toolkits\Mail\Views\VideoEnded;
use Surface\Contracts\Toolkits\Mail\Views\VideoFailed;
use Surface\Contracts\Toolkits\Mail\Views\VideoPaused;
use Surface\Contracts\Toolkits\Mail\Views\VideoPlaying;

abstract class TKVideo extends TKPrimitive implements VideoContract
{
    protected ?string $source;

    protected bool $playing = false;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        ?string $source = null,
    ) {
        $this->source = $source;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applySource(?string $source): void;

    abstract protected function applyPlay(): void;

    abstract protected function applyPause(): void;

    public function source(): ?string { return $this->source; }

    public function setSource(?string $source): static
    {
        $this->guardLive();
        if ($this->source !== $source) {
            $this->source = $source;
            $this->applySource($source);
        }

        return $this;
    }

    public function play(): static
    {
        $this->guardLive();
        $this->playing = true;
        $this->applyPlay();

        return $this;
    }

    public function pause(): static
    {
        $this->guardLive();
        $this->playing = false;
        $this->applyPause();

        return $this;
    }

    public function isPlaying(): bool { return $this->playing; }

    protected function startedPlaying(): void
    {
        $this->playing = true;
        $this->post(new VideoPlaying($this->kit->name(), $this->path(), $this->uuid()));
    }

    protected function paused(): void
    {
        $this->playing = false;
        $this->post(new VideoPaused($this->kit->name(), $this->path(), $this->uuid()));
    }

    protected function ended(): void
    {
        $this->playing = false;
        $this->post(new VideoEnded($this->kit->name(), $this->path(), $this->uuid()));
    }

    protected function failed(string $error): void
    {
        $this->playing = false;
        $this->post(new VideoFailed($this->kit->name(), $this->path(), $this->uuid(), $error));
    }
}
