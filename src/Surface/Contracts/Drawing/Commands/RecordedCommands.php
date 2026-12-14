<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * A recorded sequence of drawing commands that can be played onto any receiver.
 */
interface RecordedCommands
{
    public function status(): BufferStatus;

    public function play(DrawingCommands $onto): void;

    public function count(): int;

    /**
     * Whether the buffer paints its whole clip: it holds a paint command, directly or in a buffer
     * it nests.
     */
    public function paintsWholeClip(): bool;

    public function equals(self $other): bool;
}
