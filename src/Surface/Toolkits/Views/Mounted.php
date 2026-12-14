<?php

namespace Surface\Toolkits\Views;

use Surface\Toolkits\Views\Elements\Element;
use Surface\Contracts\Toolkits\UI\TKPrimitive;

final class Mounted
{
    /** @var list<Mounted> */
    public array $children = [];

    public int $serial = 0;

    public ?int $slot = null;

    public ?Component $component = null;

    /** @var list<Component> */
    public array $inner = [];

    public ?Element $rendered = null;

    public function __construct(
        public TKPrimitive $primitive,
        public ?Element $element = null,
    ) {}

    public function described(): Element
    {
        return $this->rendered ?? $this->element;
    }
}
