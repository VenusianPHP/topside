<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Toolkits\Views\Component;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\Exceptions\ViewException;

final class ComponentElement extends Element
{
    /**
     * @param class-string<Component> $class
     * @param array<string, mixed> $props
     */
    public function __construct(
        public readonly string $class,
        private readonly array $props = [],
    ) {}

    public function kind(): string
    {
        return 'component';
    }

    /**
     * @return array<string, mixed>
     */
    public function assigned(): array
    {
        return $this->props;
    }

    /**
     * @return list<Element|null>
     */
    public function slot(): array
    {
        return $this->children;
    }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->class === $this->class;
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        throw new ViewException("ComponentElement [{$this->class}] is expanded by Mounter before building.");
    }
}
