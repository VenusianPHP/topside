<?php

namespace Surface\Toolkits;

use Surface\Contracts\Toolkits\Mailbox;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Collects toolkit mail for delivery.
 *
 * When a Voyager Loop is attached, flush() delivers queued mail into Loop::post() as signals.
 * Without an attached loop (Sketchland), callers pull queued mail per tick with drain().
 */
class ToolkitMailbox implements Mailbox
{
    /** @var list<object> */
    protected array $queue = [];

    /** @var array<string, int> */
    protected array $latestIndex = [];

    protected ?LoopInterface $loop = null;

    public function post(object $mail): void
    {
        $this->queue[] = $mail;
    }

    public function postLatest(string $key, object $mail): void
    {
        if (isset($this->latestIndex[$key])) {
            $this->queue[$this->latestIndex[$key]] = $mail;

            return;
        }

        $this->latestIndex[$key] = count($this->queue);
        $this->queue[] = $mail;
    }

    public function attachLoop(LoopInterface $loop): static
    {
        $this->loop = $loop;

        return $this;
    }

    public function detachLoop(): static
    {
        $this->loop = null;

        return $this;
    }

    public function flush(): int
    {
        if (is_null($this->loop) || $this->queue === []) {
            return 0;
        }

        $items = $this->drain();
        foreach ($items as $mail) {
            $this->loop->post($mail);
        }

        return count($items);
    }

    /**
     * @return list<object>
     */
    public function drain(): array
    {
        $items = $this->queue;
        $this->queue = [];
        $this->latestIndex = [];

        return $items;
    }

    public function pending(): int
    {
        return count($this->queue);
    }

    public function clear(): void
    {
        $this->queue = [];
        $this->latestIndex = [];
    }
}
