<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Toolkits\UI\ScrollPosition;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKScrollView;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class ScrollView extends Element
{
    private int $spacing = 0;

    private ?ScrollPosition $position = null;

    public function __construct(
        private readonly bool $horizontal = false,
        private readonly bool $vertical = true,
    ) {}

    public static function make(bool $horizontal = false, bool $vertical = true): self { return new self($horizontal, $vertical); }

    public function spacing(int $spacing): self
    {
        $this->spacing = $spacing;

        return $this;
    }

    /**
     * @param ScrollPosition|null $position the view's hold on where this is scrolled to, the same one on every render
     */
    public function position(?ScrollPosition $position): self
    {
        $this->position = $position;

        return $this;
    }

    /**
     * @param Closure(int, int, int, int): void $handler called with how far across and down it is scrolled, and the width and height of what is seen, in points
     */
    public function onScroll(Closure $handler): self
    {
        $this->handlers['scroll'] = $handler;

        return $this;
    }

    public function onResized(Closure $handler): self
    {
        $this->handlers['resized'] = $handler;

        return $this;
    }

    public function kind(): string { return 'scrollView'; }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->horizontal === $this->horizontal && $other->vertical === $this->vertical;
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->scrollView($name, $this->horizontal, $this->vertical); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKScrollView && (!$before instanceof self || $before->spacing !== $this->spacing)) {
            $primitive->setSpacing($this->spacing);
        }

        parent::apply($primitive, $before);

        // Bound last, since it may ask the view to scroll.
        if ($primitive instanceof TKScrollView) {
            $this->position?->bind($primitive);
        }
    }
}
