<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\NutsAndBolts\Color;
use Surface\Contracts\Toolkits\UI\Alignment;
use Surface\Contracts\Toolkits\UI\Border;
use Surface\Contracts\Toolkits\UI\Corners;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\FontSpec;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\Transition;

abstract class Element
{
    protected string|int|null $key = null;

    protected ?string $name = null;

    protected bool $visible = true;

    protected bool $enabled = true;

    protected ?Style $style = null;

    /** @var list<Element|null> */
    protected array $children = [];

    /** @var array<string, Closure> */
    protected array $handlers = [];

    abstract public function kind(): string;

    abstract public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive;

    public function key(string|int $key): static
    {
        $this->key = $key;

        return $this;
    }

    public function keyed(): string|int|null
    {
        return $this->key;
    }

    public function name(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function named(): ?string
    {
        return $this->name;
    }

    public function visible(bool $visible = true): static
    {
        $this->visible = $visible;

        return $this;
    }

    public function enabled(bool $enabled = true): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function disabled(): static
    {
        return $this->enabled(false);
    }

    public function style(): Style
    {
        return $this->style ?? Style::empty();
    }

    public function fill(Fill|string|bool $fill = true): static
    {
        $this->style = $this->style()->withFill(Fill::parse($fill));

        return $this;
    }

    public function align(Alignment|string|null $align): static
    {
        $this->style = $this->style()->withAlign(is_null($align) ? null : Alignment::parse($align));

        return $this;
    }

    /**
     * @param Size|string|array{0: int|float|string, 1: int|float|string}|null $size
     */
    public function minSize(Size|string|array|null $size): static
    {
        $this->style = $this->style()->withMinSize(is_null($size) ? null : Size::parse($size));

        return $this;
    }

    /**
     * @param Size|string|array{0: int|float|string, 1: int|float|string}|null $size
     */
    public function maxSize(Size|string|array|null $size): static
    {
        $this->style = $this->style()->withMaxSize(is_null($size) ? null : Size::parse($size));

        return $this;
    }

    /**
     * @param Insets|string|array<int, int|float|string>|int|null $margin
     */
    public function margin(Insets|string|array|int|null $margin): static
    {
        $this->style = $this->style()->withMargin(is_null($margin) ? null : Insets::parse($margin));

        return $this;
    }

    /**
     * @param Insets|string|array<int, int|float|string>|int|null $padding
     */
    public function padding(Insets|string|array|int|null $padding): static
    {
        $this->style = $this->style()->withPadding(is_null($padding) ? null : Insets::parse($padding));

        return $this;
    }

    public function background(Color|string|null $color): static
    {
        $this->style = $this->style()->withBackground(is_null($color) ? null : Color::parse($color));

        return $this;
    }

    /**
     * @param Corners|string|array<int, int|float|string>|int|null $radius
     */
    public function cornerRadius(Corners|string|array|int|null $radius): static
    {
        $this->style = $this->style()->withCornerRadius(is_null($radius) ? null : Corners::parse($radius));

        return $this;
    }

    public function border(Border|string|null $border): static
    {
        $this->style = $this->style()->withBorder(is_null($border) ? null : Border::parse($border));

        return $this;
    }

    public function clip(bool $clip = true): static
    {
        $this->style = $this->style()->withClip($clip);

        return $this;
    }

    public function cursor(Cursor|string|null $cursor): static
    {
        $this->style = $this->style()->withCursor(is_null($cursor) ? null : Cursor::parse($cursor));

        return $this;
    }

    public function tooltip(?string $tooltip): static
    {
        $this->style = $this->style()->withTooltip($tooltip);

        return $this;
    }

    /**
     * @param Transition|string|array{0: \Surface\Contracts\Toolkits\UI\TKTransition|string, 1?: int|float}|null $transition
     */
    public function appear(Transition|string|array|null $transition): static
    {
        $this->style = $this->style()->withAppear(is_null($transition) ? null : Transition::parse($transition));

        return $this;
    }

    /**
     * @param Transition|string|array{0: \Surface\Contracts\Toolkits\UI\TKTransition|string, 1?: int|float}|null $transition
     */
    public function disappear(Transition|string|array|null $transition): static
    {
        $this->style = $this->style()->withDisappear(is_null($transition) ? null : Transition::parse($transition));

        return $this;
    }

    public function font(FontSpec|string|int|float|null $font): static
    {
        $this->style = $this->style()->withFont(is_null($font) ? null : FontSpec::parse($font));

        return $this;
    }

    public function color(Color|string|null $color): static
    {
        $this->style = $this->style()->withColor(is_null($color) ? null : Color::parse($color));

        return $this;
    }

    public function textAlign(TextAlign|string|null $textAlign): static
    {
        $this->style = $this->style()->withTextAlign(is_null($textAlign) ? null : TextAlign::parse($textAlign));

        return $this;
    }

    public function wrap(bool $wrap = true): static
    {
        $this->style = $this->style()->withWrap($wrap);

        return $this;
    }

    public function with(?Element ...$children): static
    {
        array_push($this->children, ...array_values($children));

        return $this;
    }

    /**
     * @return list<Element|null>
     */
    public function children(): array
    {
        return $this->children;
    }

    /**
     * @return array<string, Closure>
     */
    public function handlers(): array
    {
        return $this->handlers;
    }

    public function sameShape(self $other): bool
    {
        return static::class === $other::class;
    }

    public function apply(TKPrimitive $primitive, ?self $before): void
    {
        $style = $this->style();
        if (is_null($before) || !$style->equals($before->style())) {
            $primitive->setStyle($style);
        }

        if (is_null($before) || $before->visible !== $this->visible) {
            $primitive->setVisible($this->visible);
        }

        if (is_null($before) || $before->enabled !== $this->enabled) {
            $primitive->setEnabled($this->enabled);
        }

        if ($primitive instanceof TKPrimitiveGroup) {
            $clickable = isset($this->handlers['click']);
            if (is_null($before) || isset($before->handlers['click']) !== $clickable) {
                $primitive->setClickable($clickable);
            }
        }
    }

    public function inherit(self $outer): void
    {
        if (!is_null($outer->key) && is_null($this->key)) {
            $this->key = $outer->key;
        }
        if (!is_null($outer->name) && is_null($this->name)) {
            $this->name = $outer->name;
        }
        if (!$outer->visible) {
            $this->visible = false;
        }
        if (!$outer->enabled) {
            $this->enabled = false;
        }
        if (!is_null($outer->style)) {
            $this->style = $this->style()->overlay($outer->style);
        }
    }

    /**
     * @param list<Element|null> $slot
     */
    public function fillSlot(array $slot): bool
    {
        $expanded = [];
        $found = false;

        foreach ($this->children as $child) {
            if ($child instanceof Children) {
                array_push($expanded, ...$slot);
                $found = true;
            } else {
                if (!is_null($child) && $child->fillSlot($slot)) {
                    $found = true;
                }
                $expanded[] = $child;
            }
        }

        $this->children = $expanded;

        return $found;
    }
}
