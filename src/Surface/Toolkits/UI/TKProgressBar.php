<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKProgressBar as ProgressBarContract;

abstract class TKProgressBar extends TKPrimitive implements ProgressBarContract
{
    protected ?float $fraction;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        ?float $fraction = 0.0,
    ) {
        $this->fraction = is_null($fraction) ? null : max(0.0, min(1.0, $fraction));

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyFraction(?float $fraction): void;

    public function fraction(): ?float
    {
        return $this->fraction;
    }

    public function setFraction(?float $fraction): static
    {
        $this->guardLive();
        $clamped = is_null($fraction) ? null : max(0.0, min(1.0, $fraction));

        if ($this->fraction !== $clamped) {
            $this->fraction = $clamped;
            $this->quietly(fn () => $this->applyFraction($clamped));
        }

        return $this;
    }
}
