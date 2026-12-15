<?php

namespace Surface\Contracts\Media;

/**
 * One playing of a sound. It plays to its end whether or not it is held; once it has ended, or was
 * stopped, its calls do nothing.
 */
interface Voice
{
    public function stop(): void;

    public function pause(): void;

    public function resume(): void;

    /**
     * @param float $volume 0.0 to 1.0
     */
    public function setVolume(float $volume): void;

    public function playing(): bool;
}
