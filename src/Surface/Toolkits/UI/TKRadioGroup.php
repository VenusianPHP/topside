<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\Mail\Views\SelectionChanged;
use Surface\Contracts\Toolkits\UI\TKRadioGroup as RadioGroupContract;

abstract class TKRadioGroup extends TKPrimitive implements RadioGroupContract
{
    /** @var list<string> */
    protected array $options;

    protected int $selected;

    /** @var list<int> */
    protected array $disabledOptions = [];

    /**
     * @param list<string> $options
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        array $options = [],
        int $selected = 0,
        protected readonly bool $horizontal = false,
    ) {
        $this->options = array_values($options);
        $this->selected = $this->clamp($selected);

        parent::__construct($name, $kit, $parent);
    }

    /**
     * Shows these options in place of the ones before. applySelected() and applyDisabledOptions() follow it.
     *
     * @param list<string> $options
     */
    abstract protected function applyOptions(array $options): void;

    /** Shows this option as the only one selected; none for -1. */
    abstract protected function applySelected(int $index): void;

    /**
     * Lets a person choose every option but these. While the group is disabled none can be chosen.
     *
     * @param list<int> $indexes
     */
    abstract protected function applyDisabledOptions(array $indexes): void;

    public function options(): array
    {
        return $this->options;
    }

    public function setOptions(array $options): static
    {
        $this->guardLive();
        $options = array_values($options);

        if ($this->options !== $options) {
            $this->options = $options;
            $this->selected = $this->clamp($this->selected);
            $this->quietly(function (): void {
                $this->applyOptions($this->options);
                $this->applySelected($this->selected);
                $this->applyDisabledOptions($this->disabledOptions);
            });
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
        $index = $this->clamp($index);

        if ($this->selected !== $index) {
            $this->selected = $index;
            $this->quietly(fn () => $this->applySelected($index));
        }

        return $this;
    }

    public function disabledOptions(): array
    {
        return $this->disabledOptions;
    }

    public function setDisabledOptions(array $indexes): static
    {
        $this->guardLive();
        $indexes = array_values(array_unique($indexes));
        sort($indexes);

        if ($this->disabledOptions !== $indexes) {
            $this->disabledOptions = $indexes;
            $this->quietly(fn () => $this->applyDisabledOptions($indexes));
        }

        return $this;
    }

    public function horizontal(): bool
    {
        return $this->horizontal;
    }

    /**
     * A toolkit calls this as a person chooses an option. One that cannot be chosen is put back: the library
     * may have shown it as selected already.
     */
    protected function chosen(int $index): void
    {
        if ($index === $this->selected) {
            return;
        }

        if (!$this->isEnabled() || !isset($this->options[$index]) || in_array($index, $this->disabledOptions, true)) {
            $this->quietly(fn () => $this->applySelected($this->selected));

            return;
        }

        $this->selected = $index;
        $this->post(new SelectionChanged($this->kit->name(), $this->path(), $this->uuid(), $index));
    }

    private function clamp(int $index): int
    {
        return $this->options === [] ? -1 : max(0, min($index, count($this->options) - 1));
    }
}
