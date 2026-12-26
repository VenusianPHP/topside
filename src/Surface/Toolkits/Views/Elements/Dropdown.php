<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKDropdown;
use Surface\Contracts\Toolkits\UI\OptionIcon;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Dropdown extends Element
{
    /** @var list<array{symbol?: ?string, file?: ?string}> */
    /** @var list<OptionIcon|null> */
    private array $icons = [];

    private bool $iconOnly = false;

    /**
     * @param list<string> $options
     */
    public function __construct(
        private array $options = [],
        private int $selected = 0,
    ) {}

    /**
     * @param list<string> $options
     */
    public static function make(array $options = [], int $selected = 0): self
    {
        return new self($options, $selected);
    }

    public function selected(int $index): self
    {
        $this->selected = $index;

        return $this;
    }

    /**
     * @param list<array{symbol?: ?string, file?: ?string}> $icons
     */
    /**
     * The icon beside each option, by the option's index: an OptionIcon, a symbol's name, or an
     * array with a symbol and a file; null where an option has none.
     *
     * @param list<OptionIcon|string|array{symbol?: ?string, file?: ?string}|null> $icons
     */
    public function icons(array $icons): self
    {
        $this->icons = array_map(static fn (OptionIcon|string|array|null $icon): ?OptionIcon => OptionIcon::parse($icon), array_values($icons));

        return $this;
    }

    public function iconOnly(bool $iconOnly = true): self
    {
        $this->iconOnly = $iconOnly;

        return $this;
    }

    public function onChange(Closure $handler): self
    {
        $this->handlers['change'] = $handler;

        return $this;
    }

    public function kind(): string { return 'dropdown'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->dropdown($name, $this->options, $this->selected);
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKDropdown) {
            if (!$before instanceof self || $before->options !== $this->options) {
                $primitive->setOptions($this->options);
            }
            if (!$before instanceof self || $before->selected !== $this->selected) {
                $primitive->setSelected($this->selected);
            }
            if (!$before instanceof self || $before->icons != $this->icons) {
                $primitive->setIcons($this->icons);
            }
            if (!$before instanceof self || $before->iconOnly !== $this->iconOnly) {
                $primitive->setIconOnly($this->iconOnly);
            }
        }

        parent::apply($primitive, $before);
    }
}
