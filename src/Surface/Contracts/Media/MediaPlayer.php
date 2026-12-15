<?php

namespace Surface\Contracts\Media;

/**
 * What an application plays a source with. It is played for as long as the application holds the player.
 */
interface MediaPlayer
{
    /**
     * Begins opening a file path, or an address with a scheme, in place of the source it had.
     */
    public function open(string $source): bool;

    public function close(): static;

    /**
     * Plays from where it is, or from the start once it has ended. Asked while the source is opening,
     * it plays as soon as it is ready.
     */
    public function play(): static;

    public function pause(): static;

    public function seek(float $seconds): static;

    /**
     * @param float $volume 0.0 to 1.0
     */
    public function setVolume(float $volume): static;

    public function setMuted(bool $muted): static;

    public function setLoop(bool $loop): static;

    public function source(): ?string;

    /**
     * What it was doing at the last turn, which is what its mail has said.
     */
    public function status(): MediaStatus;

    public function error(): ?string;

    public function position(): float;

    public function duration(): ?float;

    /**
     * @return array{int, int}|null the picture's width and height in pixels
     */
    public function size(): ?array;

    /**
     * The picture due now, for a painter to draw; null when it is the one answered last.
     */
    public function frame(): ?VideoFrame;
}
