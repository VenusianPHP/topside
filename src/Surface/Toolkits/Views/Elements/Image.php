<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKImage;
use Surface\Contracts\Toolkits\UI\ImageScaling;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Image extends Element
{
    private ImageScaling $scaling = ImageScaling::FIT;

    public function __construct(
        private ?string $file = null,
    ) {}

    public static function make(?string $file = null): self { return new self($file); }

    public function scaling(ImageScaling|string $scaling): self
    {
        $this->scaling = ImageScaling::parse($scaling);

        return $this;
    }

    public function kind(): string { return 'image'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->image($name, $this->file); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKImage) {
            if (!$before instanceof self || $before->scaling !== $this->scaling) {
                $primitive->setScaling($this->scaling);
            }
            if (!$before instanceof self || $before->file !== $this->file) {
                $primitive->setFile($this->file);
            }
        }

        parent::apply($primitive, $before);
    }
}
