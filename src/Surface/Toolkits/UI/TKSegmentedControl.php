<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKSegmentedControl as SegmentedControlContract;
use Surface\Contracts\Toolkits\Mail\Views\SelectionChanged;

abstract class TKSegmentedControl extends TKPrimitive implements SegmentedControlContract
{
    /** @var list<string> */
    protected array $segments;

    protected int $selected;

    /**
     * @param list<string> $segments
     */
    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        array $segments = [],
        int $selected = 0,
    ) {
        $this->segments = array_values($segments);
        $this->selected = $this->clamp($selected);

        parent::__construct($name, $kit, $parent);
    }

    /**
     * @param list<string> $segments
     */
    abstract protected function applySegments(array $segments): void;

    abstract protected function applySelected(int $index): void;

    public function segments(): array { return $this->segments; }

    public function setSegments(array $segments): static
    {
        $this->guardLive();
        $values = array_values($segments);
        if ($this->segments !== $values) {
            $this->segments = $values;
            $this->selected = $this->clamp($this->selected);
            $this->quietly(fn () => $this->applySegments($values));
            $this->quietly(fn () => $this->applySelected($this->selected));
        }

        return $this;
    }

    public function selected(): int { return $this->selected; }

    public function setSelected(int $index): static
    {
        $this->guardLive();
        $clamped = $this->clamp($index);
        if ($this->selected !== $clamped) {
            $this->selected = $clamped;
            $this->quietly(fn () => $this->applySelected($clamped));
        }

        return $this;
    }

    protected function changed(int $index): void
    {
        $index = $this->clamp($index);
        if ($this->selected === $index) {
            return;
        }

        $this->selected = $index;
        $this->post(new SelectionChanged($this->kit->name(), $this->path(), $this->uuid(), $this->selected));
    }

    private function clamp(int $index): int
    {
        return $this->segments === [] ? -1 : max(0, min($index, count($this->segments) - 1));
    }
}
