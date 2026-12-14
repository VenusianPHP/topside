<?php

namespace Surface\Toolkits\Menus;

use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\BarNodeKind;
use Surface\Contracts\Toolkits\Menus\StandardKind;

final readonly class About implements MenuNode
{
    public function __construct(
        public string $name,
        public string $version,
        public string $id = 'standard.about',
        public ?string $label = null,
        public bool $enabled = true,
    ) {}

    public static function panel(string $name, string $version, ?string $id = null, ?string $label = null): self
    {
        return new self($name, $version, $id ?? 'standard.about', $label ?? "About {$name}");
    }

    public function standardKind(): StandardKind
    {
        return StandardKind::ABOUT;
    }

    public function kind(): BarNodeKind
    {
        return BarNodeKind::STANDARD;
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
