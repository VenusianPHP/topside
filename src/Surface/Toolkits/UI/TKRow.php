<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\Justify;
use Surface\Contracts\Toolkits\UI\TKRow as RowContract;

abstract class TKRow extends TKPrimitiveGroup implements RowContract
{
    protected int $spacing;

    protected Insets $padding;

    protected Justify $justify = Justify::START;

    protected bool $homogeneous = false;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        int $spacing = 0,
        Insets|int $padding = 0,
    ) {
        $this->spacing = max(0, $spacing);
        $this->padding = Insets::from($padding);

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applySpacing(int $spacing): void;

    abstract protected function applyPadding(Insets $padding): void;

    /**
     * Holds the children at the start, the middle or the end of the axis. A toolkit that packs
     * its children one way leaves this as it is.
     */
    protected function applyJustify(Justify $justify): void {}

    /**
     * Gives every child the same width, or lets each keep its own. A toolkit whose row has one
     * way of sharing its width leaves this as it is.
     */
    protected function applyHomogeneous(bool $homogeneous): void {}

    public function spacing(): int
    {
        return $this->spacing;
    }

    public function setSpacing(int $spacing): static
    {
        $this->guardLive();
        $spacing = max(0, $spacing);

        if ($this->spacing !== $spacing) {
            $this->spacing = $spacing;
            $this->quietly(fn () => $this->applySpacing($spacing));
        }

        return $this;
    }

    public function homogeneous(): bool
    {
        return $this->homogeneous;
    }

    public function setHomogeneous(bool $homogeneous): static
    {
        $this->guardLive();

        if ($this->homogeneous !== $homogeneous) {
            $this->homogeneous = $homogeneous;
            $this->quietly(fn () => $this->applyHomogeneous($homogeneous));
        }

        return $this;
    }

    public function justify(): Justify
    {
        return $this->justify;
    }

    public function setJustify(Justify $justify): static
    {
        $this->guardLive();

        if ($this->justify !== $justify) {
            $this->justify = $justify;
            $this->quietly(fn () => $this->applyJustify($justify));
        }

        return $this;
    }

    public function padding(): Insets
    {
        return $this->padding;
    }

    public function setPadding(Insets|int $padding): static
    {
        $this->guardLive();
        $insets = Insets::from($padding);

        if ($this->padding != $insets) {
            $this->padding = $insets;
            $this->quietly(fn () => $this->applyPadding($insets));
        }

        return $this;
    }
}
