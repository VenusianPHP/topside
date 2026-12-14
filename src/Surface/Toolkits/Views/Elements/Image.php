<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKImage;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Image extends Element
{
    private string $scaling = 'fit';

    public function __construct(
        private ?string $file = null,
    ) {}

    public static function make(?string $file = null): self { return new self($file); }

    public function scaling(string $scaling): self
    {
        $this->scaling = $scaling;

        return $this;
    }

    public function kind(): string { return 'image'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->image($name, $this->file); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKImage && (!$before instanceof self || $before->file !== $this->file)) {
            $primitive->setFile($this->file);
        }

        parent::apply($primitive, $before);
    }
}
