<?php

namespace Surface\Contracts\Toolkits;

use Voyager\Contracts\IOPools\Loop as LoopInterface;

interface Mailbox
{
    public function post(object $mail): void;

    public function postLatest(string $key, object $mail): void;

    public function attachLoop(LoopInterface $loop): static;

    public function detachLoop(): static;

    public function flush(): int;

    /**
     * @return list<object>
     */
    public function drain(): array;

    public function pending(): int;

    public function clear(): void;
}
