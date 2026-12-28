<?php

namespace Surface\Toolkits\UI;

use Surface\Toolkits\UI\Concerns\RunsAheadOfItsView;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKTextInput as TextInputContract;
use Surface\Contracts\Toolkits\Mail\Views\TextBlurred;
use Surface\Contracts\Toolkits\Mail\Views\TextCancelled;
use Surface\Contracts\Toolkits\Mail\Views\TextChanged;
use Surface\Contracts\Toolkits\Mail\Views\TextFocused;
use Surface\Contracts\Toolkits\Mail\Views\TextSubmitted;

abstract class TKTextInput extends TKPrimitive implements TextInputContract
{
    use RunsAheadOfItsView;

    protected string $value;

    protected ?string $placeholder;

    protected bool $secret = false;

    protected bool $borderless = false;

    protected bool $search = false;

    protected bool $focused = false;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $value = '',
        ?string $placeholder = null,
    ) {
        $this->value = $value;
        $this->placeholder = $placeholder;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyValue(string $value): void;

    abstract protected function applyPlaceholder(?string $placeholder): void;

    /**
     * Hides or shows what is typed. A toolkit with no hidden entry leaves this as it is.
     */
    protected function applySecret(bool $secret): void {}

    /**
     * Draws the field with or without the toolkit's own frame. A toolkit whose field has one look
     * leaves this as it is.
     */
    protected function applyBorderless(bool $borderless): void {}

    /**
     * Makes the field the toolkit's search field, or a plain one again. A toolkit with no search
     * field of its own leaves this as it is.
     */
    protected function applySearch(bool $search): void {}

    public function value(): string
    {
        return $this->value;
    }

    public function setValue(string $value): static
    {
        $this->guardLive();

        if (!$this->isBehind($value) && $this->value !== $value) {
            $this->value = $value;
            $this->quietly(fn () => $this->applyValue($value));
        }

        return $this;
    }

    public function secret(): bool
    {
        return $this->secret;
    }

    public function setSecret(bool $secret): static
    {
        $this->guardLive();

        if ($this->secret !== $secret) {
            $this->secret = $secret;
            $this->quietly(fn () => $this->applySecret($secret));
        }

        return $this;
    }

    public function borderless(): bool
    {
        return $this->borderless;
    }

    public function setBorderless(bool $borderless): static
    {
        $this->guardLive();

        if ($this->borderless !== $borderless) {
            $this->borderless = $borderless;
            $this->quietly(fn () => $this->applyBorderless($borderless));
        }

        return $this;
    }

    public function search(): bool
    {
        return $this->search;
    }

    public function setSearch(bool $search): static
    {
        $this->guardLive();

        if ($this->search !== $search) {
            $this->search = $search;
            $this->quietly(fn () => $this->applySearch($search));
        }

        return $this;
    }

    public function placeholder(): ?string
    {
        return $this->placeholder;
    }

    public function setPlaceholder(?string $placeholder): static
    {
        $this->guardLive();

        if ($this->placeholder !== $placeholder) {
            $this->placeholder = $placeholder;
            $this->quietly(fn () => $this->applyPlaceholder($placeholder));
        }

        return $this;
    }

    public function focused(): bool
    {
        return $this->focused;
    }

    /**
     * A toolkit calls this as the field takes or gives up the keyboard focus; each change is posted once.
     */
    protected function focusChanged(bool $focused): void
    {
        if ($this->focused === $focused) {
            return;
        }

        $this->focused = $focused;
        $mail = $focused ? TextFocused::class : TextBlurred::class;
        $this->post(new $mail($this->kit->name(), $this->path(), $this->uuid()));
    }

    protected function changed(string $value): void
    {
        if ($this->value === $value) {
            return;
        }

        $this->value = $value;
        $this->typedOn($value);
        $this->post(new TextChanged($this->kit->name(), $this->path(), $this->uuid(), $value));
    }

    /**
     * A toolkit calls this as Escape is pressed in the field.
     */
    protected function cancelled(): void
    {
        $this->post(new TextCancelled($this->kit->name(), $this->path(), $this->uuid()));
    }

    protected function submitted(string $value): void
    {
        $this->value = $value;
        $this->post(new TextSubmitted($this->kit->name(), $this->path(), $this->uuid(), $value));
    }
}
