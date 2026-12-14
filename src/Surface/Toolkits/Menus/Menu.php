<?php

namespace Surface\Toolkits\Menus;

use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\BarNodeKind;

final readonly class Menu implements MenuNode
{
    /**
     * @param list<MenuNode> $items
     */
    public function __construct(
        public string $title,
        public array $items = [],
        public ?string $id = null,
        public bool $enabled = true,
        public bool $application = false,
    ) {}

    public static function make(string $title, MenuNode ...$items): self
    {
        return new self($title, array_values($items));
    }

    public static function application(MenuNode ...$items): self
    {
        return new self('', array_values($items), id: 'menu.application', application: true);
    }

    public function id(?string $id): self
    {
        return new self($this->title, $this->items, $id, $this->enabled, $this->application);
    }

    public function items(MenuNode ...$items): self
    {
        return new self($this->title, [...$this->items, ...array_values($items)], $this->id, $this->enabled, $this->application);
    }

    public function enabled(bool $enabled = true): self
    {
        return new self($this->title, $this->items, $this->id, $enabled, $this->application);
    }

    public function disabled(): self
    {
        return $this->enabled(false);
    }

    public function kind(): BarNodeKind
    {
        return BarNodeKind::MENU;
    }

    public function key(): ?string
    {
        return $this->id ?? $this->title;
    }

    public function shownOn(bool $mac): bool
    {
        return true;
    }
}
