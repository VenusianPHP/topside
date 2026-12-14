<?php

namespace Surface\Toolkits\Menus;

use Surface\Contracts\Toolkits\Menus\ShortcutKey;
use Surface\Contracts\Toolkits\Exceptions\MenuException;

final readonly class Shortcut
{
    public function __construct(
        public ShortcutKey $key,
        public bool $primary = false,
        public bool $shift = false,
        public bool $alt = false,
        public bool $ctrl = false,
    ) {}

    public static function of(string $spec): self
    {
        $parts = array_values(array_filter(
            array_map('trim', explode('+', $spec)),
            static fn(string $part): bool => $part !== '',
        ));

        if ($parts === []) {
            throw new MenuException("Shortcut cannot be empty.");
        }

        $keyPart = array_pop($parts);
        $key = ShortcutKey::named($keyPart);

        if (is_null($key)) {
            throw new MenuException("Unknown shortcut key [{$keyPart}] in [{$spec}].");
        }

        $primary = false;
        $shift = false;
        $alt = false;
        $ctrl = false;

        foreach ($parts as $modifier) {
            match (strtolower($modifier)) {
                'primary', 'cmd', 'command', 'meta', 'super' => $primary = true,
                'shift' => $shift = true,
                'alt', 'option', 'opt' => $alt = true,
                'ctrl', 'control' => $ctrl = true,
                default => throw new MenuException("Unknown shortcut modifier [{$modifier}] in [{$spec}]."),
            };
        }

        if (!$primary && !$alt && !$ctrl && !$key->standsAlone()) {
            throw new MenuException("Shortcut [{$spec}] needs a modifier (Primary, Ctrl, or Alt).");
        }

        return new self($key, $primary, $shift, $alt, $ctrl);
    }

    public function toSpec(): string
    {
        $parts = [];
        if ($this->primary) {
            $parts[] = 'Primary';
        }
        if ($this->ctrl) {
            $parts[] = 'Ctrl';
        }
        if ($this->alt) {
            $parts[] = 'Alt';
        }
        if ($this->shift) {
            $parts[] = 'Shift';
        }
        $parts[] = $this->key->value;

        return implode('+', $parts);
    }
}
