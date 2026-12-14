<?php

namespace Venusian\Topside\Tests\Fixtures\Toolkits;

use Closure;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\Menus\MenuDefinition;

class TestNativeMenuBar implements NativeMenuBar
{
    public ?MenuDefinition $synced = null;

    public int $syncCount = 0;

    public int $showCount = 0;

    public bool $released = false;

    public ?Closure $onActivate = null;

    public function __construct(
        public readonly ?string $windowName = null,
    ) {}

    public function sync(MenuDefinition $bar, bool $mac, Closure $onActivate): void
    {
        $this->synced = $bar;
        $this->syncCount++;
        $this->onActivate = $onActivate;
    }

    public function show(): void
    {
        $this->showCount++;
    }

    public function release(): void
    {
        $this->released = true;
    }

    public function supports(StandardKind $kind): bool
    {
        return true;
    }

    public function trigger(string $id, bool|string|null $value = null): void
    {
        if (!is_null($this->onActivate)) {
            ($this->onActivate)($id, $value);
        }
    }
}
