<?php

namespace Surface\Media\Decoding;

/**
 * Where a decoder runs. It is sent one command at a time, and answers it once. What crosses is numbers
 * and text: the memory a command names belongs to whoever sent it, and is not touched once the command
 * is answered.
 */
interface DecodingWorker
{
    /**
     * @param array<string, mixed> $command as DecodingSide::handle() takes it
     */
    public function send(array $command): void;

    /**
     * The answer to the command it was sent, once.
     *
     * @return array<string, mixed>|null null while it is not done
     */
    public function answer(): ?array;

    /**
     * Whether a command was sent whose answer was not taken yet.
     */
    public function busy(): bool;

    /**
     * The most pictures to ask for in one command.
     */
    public function pictures(): int;

    /**
     * Closes the source and lets the decoder go. It does not wait for a command that is not done.
     *
     * @param list<object> $held the memory that command writes to, which is kept until it is done
     */
    public function retire(array $held): void;
}
