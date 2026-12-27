<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;
use Surface\Contracts\Toolkits\UI\TKButton as ButtonContract;
use Surface\Contracts\Toolkits\Mail\Views\ButtonClicked;

abstract class TKButton extends TKPrimitive implements ButtonContract
{
    protected string $label;

    protected ButtonStyle $buttonStyle = ButtonStyle::PUSH;

    protected ?string $symbol = null;

    protected ?string $icon = null;

    protected IconPosition $iconPosition = IconPosition::LEADING;

    protected ButtonRole $role = ButtonRole::NORMAL;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $label = '',
    ) {
        $this->label = $label;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyLabel(string $label): void;

    /**
     * Draws the button in a style. A toolkit with only its own push button leaves this as it is.
     */
    protected function applyButtonStyle(ButtonStyle $style): void {}

    /**
     * Shows the button's icon: the picture file when there is one, else the symbol, at the position
     * given; none when both are null. A toolkit whose buttons carry no icon leaves this as it is.
     */
    protected function applyIcon(?string $symbol, ?string $file, IconPosition $position): void {}

    /**
     * Has Return press the button when it is the default one, Escape when it is the cancel one, and no key
     * otherwise. A toolkit that does not bind them leaves this as it is.
     */
    protected function applyRole(ButtonRole $role): void {}

    public function role(): ButtonRole
    {
        return $this->role;
    }

    public function setRole(ButtonRole $role): static
    {
        $this->guardLive();

        if ($this->role !== $role) {
            $this->role = $role;
            $this->quietly(fn () => $this->applyRole($role));
        }

        return $this;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->guardLive();

        if ($this->label !== $label) {
            $this->label = $label;
            $this->quietly(fn () => $this->applyLabel($label));
        }

        return $this;
    }

    public function buttonStyle(): ButtonStyle
    {
        return $this->buttonStyle;
    }

    public function setButtonStyle(ButtonStyle $style): static
    {
        $this->guardLive();

        if ($this->buttonStyle !== $style) {
            $this->buttonStyle = $style;
            $this->quietly(fn () => $this->applyButtonStyle($style));
        }

        return $this;
    }

    public function symbol(): ?string
    {
        return $this->symbol;
    }

    public function setSymbol(?string $symbol): static
    {
        $this->guardLive();

        if ($this->symbol !== $symbol) {
            $this->symbol = $symbol;
            $this->quietly(fn () => $this->applyIcon($this->symbol, $this->icon, $this->iconPosition));
        }

        return $this;
    }

    public function icon(): ?string
    {
        return $this->icon;
    }

    public function setIcon(?string $icon): static
    {
        $this->guardLive();

        if ($this->icon !== $icon) {
            $this->icon = $icon;
            $this->quietly(fn () => $this->applyIcon($this->symbol, $this->icon, $this->iconPosition));
        }

        return $this;
    }

    public function iconPosition(): IconPosition
    {
        return $this->iconPosition;
    }

    public function setIconPosition(IconPosition $position): static
    {
        $this->guardLive();

        if ($this->iconPosition !== $position) {
            $this->iconPosition = $position;
            $this->quietly(fn () => $this->applyIcon($this->symbol, $this->icon, $this->iconPosition));
        }

        return $this;
    }

    protected function clicked(): void
    {
        $this->post(new ButtonClicked($this->kit->name(), $this->path(), $this->uuid()));
    }
}
