<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKVideo extends TKPrimitive
{
    public function source(): ?string;

    public function setSource(?string $source): static;

    public function play(): static;

    public function pause(): static;

    public function isPlaying(): bool;
}
