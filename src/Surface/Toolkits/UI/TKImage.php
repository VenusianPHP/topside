<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\ImageScaling;
use Surface\Contracts\Toolkits\UI\TKImage as ImageContract;

abstract class TKImage extends TKPrimitive implements ImageContract
{
    protected ?string $file;

    protected ImageScaling $scaling = ImageScaling::FIT;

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

    /**
     * Sizes the picture into its frame. A toolkit with one way of showing a picture leaves this as
     * it is.
     */
    protected function applyScaling(ImageScaling $scaling): void {}

    public function file(): ?string { return $this->file; }

    public function scaling(): ImageScaling
    {
        return $this->scaling;
    }

    public function setScaling(ImageScaling $scaling): static
    {
        $this->guardLive();

        if ($this->scaling !== $scaling) {
            $this->scaling = $scaling;
            $this->quietly(fn () => $this->applyScaling($scaling));
        }

        return $this;
    }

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
