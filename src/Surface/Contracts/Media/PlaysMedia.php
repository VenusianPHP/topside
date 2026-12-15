<?php

namespace Surface\Contracts\Media;

/**
 * One player of a media library, which plays one source at a time. A library's package adds its driver
 * to the MediaPlayerManager, and one is made for each player an application asks for.
 *
 * Every call is made on the loop's thread. Nothing is pushed: what the library learned is answered
 * when it is asked, so a player's state changes only between two turns. A library that works on
 * threads of its own keeps that to itself.
 */
interface PlaysMedia
{
    /**
     * Begins opening a file path, or an address with a scheme. It is asked only while no source is open.
     *
     * @return bool false when it could not begin; error() then says why
     */
    public function open(string $source): bool;

    /**
     * Stops, and frees everything kept for the source. A picture still held keeps its own memory.
     */
    public function close(): void;

    /**
     * Plays from where it is. It is asked once the source is ready, never while it opens.
     */
    public function play(): void;

    public function pause(): void;

    /**
     * Goes to a time in seconds, playing on from there if it was playing. A source that had ended is
     * paused there.
     */
    public function seek(float $seconds): void;

    /**
     * @param float $volume 0.0 to 1.0; like the mute and the loop, it holds for the sources opened later
     */
    public function setVolume(float $volume): void;

    public function setMuted(bool $muted): void;

    /**
     * Has the source start again at its end, without ever being ENDED.
     */
    public function setLoop(bool $loop): void;

    /**
     * Lets the library do its work. Called once each turn of the loop while a source is open.
     */
    public function turn(): void;

    public function status(): MediaStatus;

    /**
     * Why the source cannot be played, while FAILED.
     */
    public function error(): ?string;

    /**
     * Seconds from the start.
     */
    public function position(): float;

    /**
     * Seconds; null while unknown, and for a live source.
     */
    public function duration(): ?float;

    /**
     * The picture's width and height in pixels; null without one, or while unknown.
     *
     * @return array{int, int}|null
     */
    public function size(): ?array;

    /**
     * The picture due now; null when it is the one answered last, or there is none.
     */
    public function frame(): ?VideoFrame;
}
