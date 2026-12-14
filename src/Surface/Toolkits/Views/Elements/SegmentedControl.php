<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKSegmentedControl;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class SegmentedControl extends Element
{
    /** @param list<string> $segments */
    public function __construct(
        private array $segments = [],
        private int $selected = 0,
    ) {}

    /** @param list<string> $segments */
    public static function make(array $segments = [], int $selected = 0): self { return new self($segments, $selected); }

    public function selected(int $index): self { $this->selected = $index; return $this; }

    public function onChange(Closure $handler): self { $this->handlers['change'] = $handler; return $this; }

    public function kind(): string { return 'segmentedControl'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->segmentedControl($name, $this->segments, $this->selected); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKSegmentedControl) {
            if (!$before instanceof self || $before->segments !== $this->segments) { $primitive->setSegments($this->segments); }
            if (!$before instanceof self || $before->selected !== $this->selected) { $primitive->setSelected($this->selected); }
        }
    }
}
