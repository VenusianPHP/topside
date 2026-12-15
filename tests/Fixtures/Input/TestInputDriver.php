<?php

namespace Venusian\Topside\Tests\Fixtures\Input;

use Surface\Contracts\Input\PointerSink;
use Surface\Contracts\Input\KeyboardSink;
use Surface\Contracts\Input\ReadsGamepads;
use Surface\Contracts\Input\WatchesPointers;
use Surface\Contracts\Input\GamepadSnapshot;
use Surface\Contracts\Input\WatchesKeyboards;
use Surface\Contracts\Windowing\NativeWindow;

/**
 * A driver whose library is the test: it keeps each sink it is handed, by the window's name or
 * 'machine', for the test to call as a library would, and answers the game controllers it is given.
 */
class TestInputDriver implements WatchesKeyboards, WatchesPointers, ReadsGamepads
{
    /** @var array<string, KeyboardSink> */
    public array $keyboards = [];

    /** @var array<string, PointerSink> */
    public array $pointers = [];

    /** @var array<string, bool> whether text entry is on, by window */
    public array $text = [];

    /** @var list<GamepadSnapshot> */
    public array $pads = [];

    public bool $connects = true;

    public bool $connected = false;

    public int $reads = 0;

    public function watchKeyboard(?NativeWindow $window, KeyboardSink $sink): bool
    {
        $this->keyboards[$window?->name() ?? 'machine'] = $sink;

        return true;
    }

    public function unwatchKeyboard(?NativeWindow $window): void
    {
        unset($this->keyboards[$window?->name() ?? 'machine'], $this->text[$window?->name() ?? 'machine']);
    }

    public function textEntry(?NativeWindow $window, bool $on): bool
    {
        $watched = isset($this->keyboards[$window?->name() ?? 'machine']);

        if($watched)
        {
            $this->text[$window?->name() ?? 'machine'] = $on;
        }

        return $watched;
    }

    public function watchPointer(?NativeWindow $window, PointerSink $sink): bool
    {
        $this->pointers[$window?->name() ?? 'machine'] = $sink;

        return true;
    }

    public function unwatchPointer(?NativeWindow $window): void
    {
        unset($this->pointers[$window?->name() ?? 'machine']);
    }

    public function connect(): bool
    {
        return $this->connected = $this->connected || $this->connects;
    }

    public function disconnect(): void
    {
        $this->connected = false;
    }

    public function snapshots(): array
    {
        $this->reads++;

        return $this->pads;
    }
}
