<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Spacer extends Element
{
    public static function make(): self
    {
        return new self();
    }

    public function kind(): string
    {
        return 'spacer';
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->spacer($name);
    }
}
