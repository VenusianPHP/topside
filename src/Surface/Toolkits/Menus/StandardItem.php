<?php

namespace Surface\Toolkits\Menus;

use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\BarNodeKind;
use Surface\Contracts\Toolkits\Menus\StandardKind;

final readonly class StandardItem implements MenuNode
{
    public function __construct(
        public StandardKind $standard,
        public string $id,
        public string $label,
        public ?Shortcut $shortcut = null,
        public bool $enabled = true,
    ) {}

    public static function make(StandardKind $kind, ?string $id = null, ?string $label = null): self
    {
        return new self(
            $kind,
            $id ?? "standard.{$kind->value}",
            $label ?? $kind->defaultLabel(),
            is_null($kind->defaultShortcut()) ? null : Shortcut::of($kind->defaultShortcut()),
        );
    }

    public static function quit(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::QUIT, $id, $label);
    }

    public static function about(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::ABOUT, $id, $label);
    }

    public static function preferences(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::PREFERENCES, $id, $label);
    }

    public static function cut(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::CUT, $id, $label);
    }

    public static function copy(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::COPY, $id, $label);
    }

    public static function paste(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::PASTE, $id, $label);
    }

    public static function pasteAndMatchStyle(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::PASTE_AND_MATCH_STYLE, $id, $label);
    }

    public static function editMenu(): Menu
    {
        return Menu::make(
            'Edit',
            self::undo(),
            self::redo(),
            Separator::make(),
            self::cut(),
            self::copy(),
            self::paste(),
            self::selectAll(),
        );
    }

    public static function selectAll(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::SELECT_ALL, $id, $label);
    }

    public static function undo(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::UNDO, $id, $label);
    }

    public static function redo(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::REDO, $id, $label);
    }

    public static function hide(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::HIDE, $id, $label);
    }

    public static function hideOthers(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::HIDE_OTHERS, $id, $label);
    }

    public static function showAll(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::SHOW_ALL, $id, $label);
    }

    public static function minimize(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::MINIMIZE, $id, $label);
    }

    public static function zoom(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::ZOOM, $id, $label);
    }

    public static function closeWindow(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::CLOSE_WINDOW, $id, $label);
    }

    public static function fullscreen(?string $id = null, ?string $label = null): self
    {
        return self::make(StandardKind::FULLSCREEN, $id, $label);
    }

    public function shortcut(string|Shortcut|null $shortcut): self
    {
        $resolved = is_string($shortcut) ? Shortcut::of($shortcut) : $shortcut;

        return new self($this->standard, $this->id, $this->label, $resolved, $this->enabled);
    }

    public function enabled(bool $enabled = true): self
    {
        return new self($this->standard, $this->id, $this->label, $this->shortcut, $enabled);
    }

    public function disabled(): self
    {
        return $this->enabled(false);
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
        return $mac || !$this->standard->isMacOnly();
    }
}
