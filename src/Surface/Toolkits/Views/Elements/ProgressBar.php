<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKProgressBar;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class ProgressBar extends Element
{
    public function __construct(
        private ?float $fraction = 0.0,
    ) {}

    public static function make(?float $fraction = 0.0): self
    {
        return new self($fraction);
    }

    public function fraction(?float $fraction): self
    {
        $this->fraction = $fraction;

        return $this;
    }

    public function kind(): string { return 'progressBar'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->progressBar($name, $this->fraction);
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);

        if ($primitive instanceof TKProgressBar && (!$before instanceof self || $before->fraction !== $this->fraction)) {
            $primitive->setFraction($this->fraction);
        }
    }
}
