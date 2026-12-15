<?php

namespace Surface\Media\Decoding;

use Surface\Contracts\Media\DecodesMedia;

/**
 * Runs the decoder on the loop, when its answer is asked for: a picture at a time, so no turn is long.
 */
class InlineDecodingWorker implements DecodingWorker
{
    private readonly DecodingSide $side;

    /** @var array<string, mixed>|null */
    private ?array $command = null;

    public function __construct(DecodesMedia $decoder)
    {
        $this->side = new DecodingSide($decoder);
    }

    public function send(array $command): void
    {
        $this->command = $command;
    }

    public function answer(): ?array
    {
        [$command, $this->command] = [$this->command, null];

        return is_null($command) ? null : $this->side->handle($command);
    }

    public function busy(): bool
    {
        return !is_null($this->command);
    }

    public function pictures(): int
    {
        return 1;
    }

    public function retire(array $held): void
    {
        $this->command = null;
        $this->side->handle(['do' => 'close']);
    }
}
