<?php

namespace Surface\Contracts\Media;

use Surface\Contracts\Drawing\PixelMemory;

/**
 * A library that turns a source into pictures and sound, with no clock and no speaker. Its package adds
 * it to the MediaDecoderManager, and one is made for each player that needs it.
 *
 * It holds one picture and one piece of sound at a time, each moved on by itself: a source may keep a
 * second of pictures ahead of the sound that goes with them, so whichever is not asked for waits.
 *
 * One that leavesThread() is made with no arguments, on the thread it works on.
 */
interface DecodesMedia
{
    /**
     * Whether it may run on a thread that is not the process's main thread.
     */
    public function leavesThread(): bool;

    /**
     * Opens a file path, or an address with a scheme.
     *
     * @param SoundFormat|null $sound what its sound is converted to; null to leave its sound out
     * @return MediaInfo|null null when it cannot be read; error() then says why
     */
    public function open(string $source, ?SoundFormat $sound): ?MediaInfo;

    /**
     * Moves on to the next picture.
     *
     * @return bool false when there is none: at the end, or when error() says why
     */
    public function nextPicture(): bool;

    /**
     * Seconds from the start of the source to the picture it holds.
     */
    public function pictureTime(): float;

    /**
     * Writes the picture it holds as ARGB8888, at the size open() answered.
     */
    public function writePicture(PixelMemory $into): bool;

    /**
     * Moves on to the next piece of sound.
     *
     * @return bool false when there is none: at the end, or when error() says why
     */
    public function nextSound(): bool;

    /**
     * Seconds from the start of the source to the next frame of sound writeSound() would write.
     */
    public function soundTime(): float;

    /**
     * Writes what is left of the piece of sound it holds.
     *
     * @param int $room the most frames to write
     * @param bool $silent whether to write as many frames of silence instead: not every output can be
     *                     turned down
     * @return int the frames written; fewer than the room when the piece is used up
     */
    public function writeSound(int $address, int $room, bool $silent): int;

    /**
     * Goes to a time, or to the nearest place before it that can be decoded from. It holds nothing then.
     */
    public function seek(float $seconds): bool;

    public function error(): ?string;

    public function close(): void;
}
