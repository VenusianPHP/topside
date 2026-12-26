<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\OptionIcon;
use Surface\Contracts\Toolkits\UI\TKDropdown as DropdownContract;
use Surface\Contracts\Toolkits\Mail\Views\SelectionChanged;

abstract class TKDropdown extends TKPrimitive implements DropdownContract
{
    /** @var list<string> */
    protected array $options;

    protected int $selected;

    /** @var list<OptionIcon|null> */
    protected array $icons = [];

    protected bool $iconOnly = false;

    /**
     * @param list<string> $options
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        array $options = [],
        int $selected = 0,
    ) {
        $this->options = array_values($options);
        $this->selected = $this->clampIndex($selected);

        parent::__construct($name, $kit, $parent);
    }

    /**
     * @param list<string> $options
     */
    abstract protected function applyOptions(array $options): void;

    abstract protected function applySelected(int $index): void;

    /**
     * Shows each option's icon, and the selected one's alone on the closed dropdown when asked. A
     * toolkit whose dropdown carries no icons leaves this as it is.
     *
     * @param list<OptionIcon|null> $icons
     */
    protected function applyIcons(array $icons, bool $iconOnly): void {}

    /**
     * @return list<string>
     */
    public function options(): array
    {
        return $this->options;
    }

    /**
     * @param list<string> $options
     */
    public function setOptions(array $options): static
    {
        $this->guardLive();
        $values = array_values($options);

        if ($this->options !== $values) {
            $this->options = $values;
            $this->selected = $this->clampIndex($this->selected);
            $this->quietly(fn () => $this->applyOptions($values));
            $this->quietly(fn () => $this->applySelected($this->selected));
            // New options are new items: their icons are put on again.
            $this->quietly(fn () => $this->applyIcons($this->icons, $this->iconOnly));
        }

        return $this;
    }

    /**
     * @return list<OptionIcon|null>
     */
    public function icons(): array
    {
        return $this->icons;
    }

    /**
     * @param list<OptionIcon|null> $icons
     */
    public function setIcons(array $icons): static
    {
        $this->guardLive();
        $values = array_values($icons);

        if ($this->icons != $values) {
            $this->icons = $values;
            $this->quietly(fn () => $this->applyIcons($this->icons, $this->iconOnly));
        }

        return $this;
    }

    public function iconOnly(): bool
    {
        return $this->iconOnly;
    }

    public function setIconOnly(bool $iconOnly): static
    {
        $this->guardLive();

        if ($this->iconOnly !== $iconOnly) {
            $this->iconOnly = $iconOnly;
            $this->quietly(fn () => $this->applyIcons($this->icons, $this->iconOnly));
        }

        return $this;
    }

    public function selected(): int
    {
        return $this->selected;
    }

    public function setSelected(int $index): static
    {
        $this->guardLive();
        $clamped = $this->clampIndex($index);

        if ($this->selected !== $clamped) {
            $this->selected = $clamped;
            $this->quietly(fn () => $this->applySelected($clamped));
        }

        return $this;
    }

    protected function changed(int $index): void
    {
        $index = $this->clampIndex($index);
        if ($this->selected === $index) {
            return;
        }

        $this->selected = $index;
        $this->post(new SelectionChanged($this->kit->name(), $this->path(), $this->uuid(), $this->selected));
    }

    private function clampIndex(int $index): int
    {
        if ($this->options === []) {
            return -1;
        }

        return max(0, min($index, count($this->options) - 1));
    }
}
