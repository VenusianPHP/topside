<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKImage extends TKPrimitive
{
    public function file(): ?string;

    public function setFile(?string $file): static;
}
