<?php

namespace Surface\Toolkits\Menus;

use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\BarNodeKind;

final readonly class Item implements MenuNode
{
    public function __construct(
        public string $label,
        public string $id,
        public ?Shortcut $shortcut = null,
        public bool $enabled = true,
    ) {}

    public static function make(string $label, string $id): self
    {
        return new self($label, $id);
    }

    public function shortcut(string|Shortcut|null $shortcut): self
    {
        $resolved = is_string($shortcut) ? Shortcut::of($shortcut) : $shortcut;

        return new self($this->label, $this->id, $resolved, $this->enabled);
    }

    public function enabled(bool $enabled = true): self
    {
        return new self($this->label, $this->id, $this->shortcut, $enabled);
    }

    public function disabled(): self
    {
        return $this->enabled(false);
    }

    public function kind(): BarNodeKind
    {
        return BarNodeKind::ITEM;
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
