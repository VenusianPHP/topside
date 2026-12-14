<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKLink extends TKPrimitive
{
    public function text(): string;

    public function setText(string $text): static;

    public function url(): string;

    public function setUrl(string $url): static;
}
