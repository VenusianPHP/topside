<?php

namespace Surface\Contracts\Toolkits\UI;

/**
 * What a video and a recording share. The toolkit's own player plays it.
 */
interface TKMedia extends TKPrimitive
{
    public function source(): ?string;

    /**
     * Opens a file path or an address, paused at its start. Null lets go of what is open.
     */
    public function setSource(?string $source): static;

    /**
     * Plays from where it is. A source that has failed stays as it is.
     */
    public function play(): static;

    public function pause(): static;

    public function isPlaying(): bool;

    /**
     * Shows or hides the player's own controls.
     */
    public function setControls(bool $controls): static;

    public function controls(): bool;

    /**
     * Goes to a time in seconds from the start.
     */
    public function seek(float $seconds): static;

    /**
     * Seconds from the start.
     */
    public function position(): float;

    /**
     * Seconds; null while unknown, and for a live source.
     */
    public function duration(): ?float;

    /**
     * @param float $volume 0.0 to 1.0; like the mute and the loop, it holds for the sources set later
     */
    public function setVolume(float $volume): static;

    public function volume(): float;

    public function setMuted(bool $muted): static;

    public function isMuted(): bool;

    /**
     * Has the source start again at its end, with no mail that it ended.
     */
    public function setLoop(bool $loop): static;

    public function isLooping(): bool;
}
