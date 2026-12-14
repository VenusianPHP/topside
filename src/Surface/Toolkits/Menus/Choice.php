<?php

namespace Surface\Toolkits\Menus;

use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\BarNodeKind;
use Surface\Contracts\Toolkits\Exceptions\MenuException;

final readonly class Choice implements MenuNode
{
    /**
     * @param array<string, string> $options option value => label
     */
    public function __construct(
        public string $id,
        public array $options,
        public ?string $selected = null,
        public bool $enabled = true,
    ) {}

    /**
     * @param array<string, string> $options
     */
    public static function make(string $id, array $options, ?string $selected = null): self
    {
        if ($options === []) {
            throw new MenuException("Choice [{$id}] must define at least one option.");
        }

        if (!is_null($selected) && !array_key_exists($selected, $options)) {
            throw new MenuException("Choice [{$id}] selected option [{$selected}] is not in its options.");
        }

        return new self($id, $options, $selected);
    }

    public function selected(?string $option): self
    {
        if (!is_null($option) && !array_key_exists($option, $this->options)) {
            throw new MenuException("Choice [{$this->id}] selected option [{$option}] is not in its options.");
        }

        return new self($this->id, $this->options, $option, $this->enabled);
    }

    public function enabled(bool $enabled = true): self
    {
        return new self($this->id, $this->options, $this->selected, $enabled);
    }

    public function disabled(): self
    {
        return $this->enabled(false);
    }

    public function kind(): BarNodeKind
    {
        return BarNodeKind::CHOICE;
    }

    public function key(): ?string
    {
        return $this->id;
    }

    public function shownOn(bool $mac): bool
    {
        return true;
    }
}
