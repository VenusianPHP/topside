<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Separator extends Element
{
    public function __construct(
        private readonly bool $horizontal = true,
    ) {}

    public static function make(bool $horizontal = true): self
    {
        return new self($horizontal);
    }

    public function kind(): string { return 'separator'; }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->horizontal === $this->horizontal;
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->separator($name, $this->horizontal);
    }
}
