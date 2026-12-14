<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKImage as ImageContract;

abstract class TKImage extends TKPrimitive implements ImageContract
{
    protected ?string $file;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        ?string $file = null,
    ) {
        $this->file = $file;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyFile(?string $file): void;

    public function file(): ?string { return $this->file; }

    public function setFile(?string $file): static
    {
        $this->guardLive();
        if ($this->file !== $file) {
            $this->file = $file;
            $this->quietly(fn () => $this->applyFile($file));
        }

        return $this;
    }
}
