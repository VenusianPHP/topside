<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\Justify;
use Surface\Contracts\Toolkits\UI\TKRow;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Row extends Element
{
    private Justify $justify = Justify::START;

    private bool $homogeneous = false;

    public function __construct(
        private int $spacing = 0,
        private Insets $initialPadding = new Insets(),
    ) {
        if ($initialPadding != new Insets()) {
            $this->padding($initialPadding);
        }
    }

    public static function make(int $spacing = 0, Insets|int $padding = 0): self
    {
        return new self($spacing, Insets::from($padding));
    }

    public function spacing(int $spacing): self
    {
        $this->spacing = $spacing;

        return $this;
    }

    public function justify(Justify|string|null $justify): self
    {
        $this->justify = Justify::parse($justify);

        return $this;
    }

    public function justified(): Justify
    {
        return $this->justify;
    }

    public function homogeneous(bool $homogeneous = true): self
    {
        $this->homogeneous = $homogeneous;

        return $this;
    }

    public function isHomogeneous(): bool
    {
        return $this->homogeneous;
    }

    public function onClick(Closure $handler): self
    {
        $this->handlers['click'] = $handler;

        return $this;
    }

    public function kind(): string { return 'row'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->row($name, $this->spacing, $this->style()->padding ?? new Insets());
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        if ($primitive instanceof TKRow) {
            if (!$before instanceof self || $before->spacing !== $this->spacing) {
                $primitive->setSpacing($this->spacing);
            }
            if (!$before instanceof self || $before->justify !== $this->justify) {
                $primitive->setJustify($this->justify);
            }
            if (!$before instanceof self || $before->homogeneous !== $this->homogeneous) {
                $primitive->setHomogeneous($this->homogeneous);
            }
            $pad = $this->style()->padding ?? new Insets();
            $prevPad = $before instanceof self ? ($before->style()->padding ?? new Insets()) : null;
            if (is_null($prevPad) || !$pad->equals($prevPad)) {
                $primitive->setPadding($pad);
            }
        }

        parent::apply($primitive, $before);
    }
}
