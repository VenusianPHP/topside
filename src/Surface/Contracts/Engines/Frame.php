<?php

namespace Surface\Contracts\Engines;

/** One engine's hold on a surface: what it draws into. It draws nothing itself. */
interface Frame
{
    /** @return array{int, int} */
    public function size(): array;

    public function scale(): float;

    /** @return list<class-string> The forms this frame can be given in, most wanted first. */
    public function gives(): array;

    /**
     * The frame in $form.
     *
     * @throws EngineException When the frame cannot be given in that form.
     */
    public function give(string $form): object;

    public function release(): void;
}
