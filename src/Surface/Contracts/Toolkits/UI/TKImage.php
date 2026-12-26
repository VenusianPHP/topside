<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKImage extends TKPrimitive
{
    public function file(): ?string;

    public function setFile(?string $file): static;

    public function scaling(): ImageScaling;

    /**
     * How the picture is sized into the frame its layout gives it.
     */
    public function setScaling(ImageScaling $scaling): static;
}
