<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKMedia;
use Surface\Contracts\Toolkits\UI\TKPrimitive;

/**
 * What <Video> and <Audio> share.
 */
abstract class MediaElement extends Element
{
    protected bool $controls = false;

    protected bool $autoplay = false;

    protected bool $muted = false;

    protected bool $paused = false;

    protected bool $loop = false;

    protected float $volume = 1.0;

    public function __construct(
        protected ?string $source = null,
    ) {}

    public function controls(bool $controls = true): static
    {
        $this->controls = $controls;

        return $this;
    }

    /**
     * Plays each source as it is set. A view rendered again with the same source leaves it as it is.
     */
    public function autoplay(bool $autoplay = true): static
    {
        $this->autoplay = $autoplay;

        return $this;
    }

    /**
     * Holds the media still, or lets it run: the view pauses as this turns on and plays as it
     * turns off. A page's own play and pause control sets it.
     */
    public function paused(bool $paused = true): static
    {
        $this->paused = $paused;

        return $this;
    }

    public function muted(bool $muted = true): static
    {
        $this->muted = $muted;

        return $this;
    }

    public function loop(bool $loop = true): static
    {
        $this->loop = $loop;

        return $this;
    }

    /**
     * @param float $volume 0.0 to 1.0
     */
    public function volume(float $volume): static
    {
        $this->volume = $volume;

        return $this;
    }

    public function onPlaying(Closure $handler): static
    {
        $this->handlers['playing'] = $handler;

        return $this;
    }

    public function onPaused(Closure $handler): static
    {
        $this->handlers['paused'] = $handler;

        return $this;
    }

    public function onEnded(Closure $handler): static
    {
        $this->handlers['ended'] = $handler;

        return $this;
    }

    public function onFailed(Closure $handler): static
    {
        $this->handlers['failed'] = $handler;

        return $this;
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);

        if ($primitive instanceof TKMedia) {
            $was = $before instanceof self ? $before : null;

            if (is_null($was) || $was->controls !== $this->controls) {
                $primitive->setControls($this->controls);
            }

            if (is_null($was) || $was->muted !== $this->muted) {
                $primitive->setMuted($this->muted);
            }

            if (is_null($was) || $was->loop !== $this->loop) {
                $primitive->setLoop($this->loop);
            }

            if (is_null($was) || $was->volume !== $this->volume) {
                $primitive->setVolume($this->volume);
            }

            if (is_null($was) || $was->source !== $this->source) {
                $primitive->setSource($this->source);

                if ($this->autoplay && !$this->paused) {
                    $primitive->play();
                }
            } elseif (!is_null($was) && $was->paused !== $this->paused) {
                $this->paused ? $primitive->pause() : $primitive->play();
            }
        }
    }
}
