<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\Exceptions\ViewException;

final class Children extends Element
{
    private function __construct() {}

    public static function slot(): self
    {
        return new self();
    }

    public function kind(): string
    {
        return 'children';
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        throw new ViewException('Children::slot() cannot be built directly; Element::fillSlot() must replace it first.');
    }
}
