<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKRadioGroup;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

/**
 * Labelled options with exactly one selected. A group that runs the other way is another group, since a
 * library may fix it when the group is made.
 */
final class RadioGroup extends Element
{
    /** @var list<int> */
    private array $disabledOptions = [];

    /**
     * @param list<string> $options
     */
    public function __construct(
        private readonly array $options = [],
        private readonly int $selected = 0,
        private readonly bool $horizontal = false,
    ) {}

    /**
     * @param list<string> $options
     */
    public static function make(array $options = [], int $selected = 0, bool $horizontal = false): self
    {
        return new self($options, $selected, $horizontal);
    }

    /**
     * @param list<int> $indexes the options a person cannot choose
     */
    public function disabledOptions(array $indexes): self
    {
        $this->disabledOptions = $indexes;

        return $this;
    }

    /**
     * @param Closure(int): void $handler called with the index of the option chosen
     */
    public function onChange(Closure $handler): self
    {
        $this->handlers['change'] = $handler;

        return $this;
    }

    public function kind(): string { return 'radioGroup'; }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->horizontal === $this->horizontal;
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->radioGroup($name, $this->options, $this->selected, $this->horizontal);
    }

    /**
     * The selected index is given again when the options changed: fewer of them have brought it down, and the
     * view may be asking for the one it had.
     */
    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);

        if ($primitive instanceof TKRadioGroup) {
            $primitive->setOptions($this->options)->setDisabledOptions($this->disabledOptions);

            if (!$before instanceof self || $before->selected !== $this->selected || $before->options !== $this->options) {
                $primitive->setSelected($this->selected);
            }
        }
    }
}
