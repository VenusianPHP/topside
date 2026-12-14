<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKSplitView as SplitViewContract;
use Surface\Contracts\Toolkits\Mail\Views\SplitMoved;

abstract class TKSplitView extends TKPrimitiveGroup implements SplitViewContract
{
    protected bool $horizontal;

    protected float $position;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        bool $horizontal = true,
        float $position = 0.5,
    ) {
        $this->horizontal = $horizontal;
        $this->position = max(0.0, min(1.0, $position));

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyPosition(float $fraction): void;

    public function isHorizontal(): bool { return $this->horizontal; }

    public function position(): float { return $this->position; }

    public function setPosition(float $fraction): static
    {
        $this->guardLive();
        $clamped = max(0.0, min(1.0, $fraction));
        if ($this->position !== $clamped) {
            $this->position = $clamped;
            $this->quietly(fn () => $this->applyPosition($clamped));
        }

        return $this;
    }

    protected function moved(float $fraction): void
    {
        $fraction = max(0.0, min(1.0, $fraction));
        if (abs($this->position - $fraction) < 0.005) {
            return;
        }

        $this->position = $fraction;
        $this->post(new SplitMoved($this->kit->name(), $this->path(), $this->uuid(), $this->position));
    }
}
