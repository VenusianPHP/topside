<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKTabView as TabViewContract;
use Surface\Contracts\Toolkits\Mail\Views\TabSelected;

abstract class TKTabView extends TKPrimitiveGroup implements TabViewContract
{
    /** @var list<string> */
    protected array $titles;

    protected int $selected;

    /**
     * @param list<string> $titles
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        array $titles = [],
        int $selected = 0,
    ) {
        $this->titles = array_values($titles);
        $this->selected = max(0, $selected);

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applySelected(int $index): void;

    /**
     * @param list<string> $titles
     */
    abstract protected function applyTitles(array $titles): void;

    public function selected(): int { return $this->selected; }

    public function setSelected(int $index): static
    {
        $this->guardLive();
        $clamped = max(0, $index);
        if ($this->selected !== $clamped) {
            $this->selected = $clamped;
            $this->quietly(fn () => $this->applySelected($clamped));
        }

        return $this;
    }

    public function titles(): array { return $this->titles; }

    public function setTitles(array $titles): static
    {
        $this->guardLive();
        $values = array_values($titles);
        if ($this->titles !== $values) {
            $this->titles = $values;
            $this->quietly(fn () => $this->applyTitles($values));
        }

        return $this;
    }

    protected function tabChanged(int $index): void
    {
        $index = max(0, $index);
        if ($this->selected === $index) {
            return;
        }

        $this->selected = $index;
        $this->post(new TabSelected($this->kit->name(), $this->path(), $this->uuid(), $this->selected));
    }
}
