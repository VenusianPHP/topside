<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKSpinner;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Spinner extends Element
{
    public function __construct(
        private bool $spinning = true,
    ) {}

    public static function make(bool $spinning = true): self { return new self($spinning); }

    public function spinning(bool $spinning = true): self { $this->spinning = $spinning; return $this; }

    public function kind(): string { return 'spinner'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->spinner($name, $this->spinning); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKSpinner && (!$before instanceof self || $before->spinning !== $this->spinning)) {
            $primitive->setSpinning($this->spinning);
        }
    }
}
