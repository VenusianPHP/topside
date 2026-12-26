<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Button extends Element
{
    private ButtonStyle $buttonStyle = ButtonStyle::PUSH;

    private ButtonRole $role = ButtonRole::NORMAL;

    private ?string $symbol = null;

    private ?string $icon = null;

    private IconPosition $iconPosition = IconPosition::LEADING;

    public function __construct(
        private string $label = '',
    ) {}

    public static function make(string $label = ''): self
    {
        return new self($label);
    }

    public function buttonStyle(ButtonStyle|string|null $style): self
    {
        $this->buttonStyle = ButtonStyle::parse($style);

        return $this;
    }

    /**
     * "default" for the button Return presses, "cancel" for the one Escape does.
     */
    public function role(ButtonRole|string|null $role): self
    {
        $this->role = ButtonRole::parse($role);

        return $this;
    }

    public function symbol(?string $symbol): self
    {
        $this->symbol = $symbol;

        return $this;
    }

    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function iconPosition(IconPosition|string $position): self
    {
        $this->iconPosition = IconPosition::parse($position);

        return $this;
    }

    public function onClick(Closure $handler): self
    {
        $this->handlers['click'] = $handler;

        return $this;
    }

    public function kind(): string { return 'button'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->button($name, $this->label);
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKButton) {
            if (!$before instanceof self || $before->label !== $this->label) {
                $primitive->setLabel($this->label);
            }
            if (!$before instanceof self || $before->buttonStyle !== $this->buttonStyle) {
                $primitive->setButtonStyle($this->buttonStyle);
            }
            if (!$before instanceof self || $before->role !== $this->role) {
                $primitive->setRole($this->role);
            }
            if (!$before instanceof self || $before->iconPosition !== $this->iconPosition) {
                $primitive->setIconPosition($this->iconPosition);
            }
            if (!$before instanceof self || $before->symbol !== $this->symbol) {
                $primitive->setSymbol($this->symbol);
            }
            if (!$before instanceof self || $before->icon !== $this->icon) {
                $primitive->setIcon($this->icon);
            }
        }

        parent::apply($primitive, $before);
    }
}
