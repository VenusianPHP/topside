<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKScrollBar;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

/**
 * A scroll bar beside something that scrolls what it draws itself. A bar that runs the other way is another
 * bar, since a library fixes it when the bar is made.
 */
final class ScrollBar extends Element
{
    public function __construct(
        private readonly bool $horizontal = false,
        private readonly float $maximum = 0.0,
        private readonly float $page = 0.0,
        private readonly float $value = 0.0,
    ) {}

    public static function make(bool $horizontal = false, float $maximum = 0.0, float $page = 0.0, float $value = 0.0): self
    {
        return new self($horizontal, $maximum, $page, $value);
    }

    /**
     * @param Closure(float): void $handler called with the bar's value
     */
    public function onChange(Closure $handler): self { $this->handlers['change'] = $handler; return $this; }

    public function kind(): string { return 'scrollBar'; }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->horizontal === $this->horizontal;
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->scrollBar($name, $this->horizontal, $this->maximum, $this->page, $this->value);
    }

    /**
     * The value is given again when the maximum changed: one that shrank has brought the bar down with it,
     * and the view may be asking for the place it had.
     */
    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);

        if ($primitive instanceof TKScrollBar) {
            $primitive->setMaximum($this->maximum)->setPage($this->page);

            if (!$before instanceof self || $before->value !== $this->value || $before->maximum !== $this->maximum) {
                $primitive->setValue($this->value);
            }
        }
    }
}
