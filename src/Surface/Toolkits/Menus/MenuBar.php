<?php

namespace Surface\Toolkits\Menus;

use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\MenuDefinition;
use Surface\Contracts\Toolkits\Menus\StandardKind;

final readonly class MenuBar implements MenuDefinition
{
    /**
     * @param list<Menu> $menus
     */
    public function __construct(
        public array $menus = [],
    ) {}

    public static function make(Menu ...$menus): self
    {
        return new self(array_values($menus));
    }

    public function with(Menu ...$menus): self
    {
        return new self([...$this->menus, ...array_values($menus)]);
    }

    /**
     * @return list<Menu>
     */
    public function menus(): array
    {
        return $this->menus;
    }

    /**
     * Resolves Menu::application(...) placement for the target platform:
     * - macOS: kept as the first menu, titled with $appName when empty.
     * - Linux: its items are distributed into desktop-standard menus:
     *   Quit at the end of the first menu, About in a Help menu, Settings at the end of Edit.
     */
    public function forPlatform(bool $mac, string $appName = 'Application'): self
    {
        $appMenu = null;
        $others = [];

        foreach ($this->menus as $menu) {
            if ($menu->application) {
                $appMenu = $menu;
            } else {
                $others[] = $menu;
            }
        }

        if (is_null($appMenu)) {
            return $this;
        }

        if ($mac) {
            $title = $appMenu->title !== '' ? $appMenu->title : $appName;
            $resolved = new Menu($title, $appMenu->items, $appMenu->id, $appMenu->enabled, true);

            return new self([$resolved, ...$others]);
        }

        $quit = [];
        $about = [];
        $prefs = [];
        $extra = [];

        foreach ($appMenu->items as $item) {
            if ($item instanceof Separator) {
                continue;
            }
            if ($item instanceof About || ($item instanceof StandardItem && $item->standard === StandardKind::ABOUT)) {
                $about[] = $item;
            } elseif ($item instanceof StandardItem && $item->standard === StandardKind::QUIT) {
                $quit[] = $item;
            } elseif ($item instanceof StandardItem && $item->standard === StandardKind::PREFERENCES) {
                $prefs[] = $item;
            } elseif ($item->shownOn(false)) {
                $extra[] = $item;
            }
        }

        $result = $others;

        if ($quit !== [] || $extra !== []) {
            $tail = [...$extra, ...$quit];
            if ($result === []) {
                $result[] = new Menu('File', $tail);
            } else {
                $first = $result[0];
                $items = $first->items === [] ? $tail : [...$first->items, Separator::make(), ...$tail];
                $result[0] = new Menu($first->title, $items, $first->id, $first->enabled);
            }
        }

        if ($prefs !== []) {
            $editIdx = null;
            foreach ($result as $i => $m) {
                if (strtolower($m->title) === 'edit') {
                    $editIdx = $i;
                    break;
                }
            }
            if (is_null($editIdx)) {
                $result[] = new Menu('Edit', $prefs);
            } else {
                $edit = $result[$editIdx];
                $items = $edit->items === [] ? $prefs : [...$edit->items, Separator::make(), ...$prefs];
                $result[$editIdx] = new Menu($edit->title, $items, $edit->id, $edit->enabled);
            }
        }

        if ($about !== []) {
            $helpIdx = null;
            foreach ($result as $i => $m) {
                if (strtolower($m->title) === 'help') {
                    $helpIdx = $i;
                    break;
                }
            }
            if (is_null($helpIdx)) {
                $result[] = new Menu('Help', $about);
            } else {
                $help = $result[$helpIdx];
                $items = $help->items === [] ? $about : [...$help->items, Separator::make(), ...$about];
                $result[$helpIdx] = new Menu($help->title, $items, $help->id, $help->enabled);
            }
        }

        return new self($result);
    }

    public function findById(string $id): ?MenuNode
    {
        foreach ($this->menus as $menu) {
            $found = $this->findInMenu($menu, $id);
            if (!is_null($found)) {
                return $found;
            }
        }

        return null;
    }

    public function withToggleState(string $id, bool $checked): self
    {
        return new self(array_map(
            fn(Menu $menu): Menu => $this->replaceInMenu($menu, $id, static fn(MenuNode $node): MenuNode => $node instanceof Toggle ? $node->checked($checked) : $node),
            $this->menus,
        ));
    }

    public function withChoiceState(string $id, string $option): self
    {
        return new self(array_map(
            fn(Menu $menu): Menu => $this->replaceInMenu($menu, $id, static fn(MenuNode $node): MenuNode => $node instanceof Choice ? $node->selected($option) : $node),
            $this->menus,
        ));
    }

    private function findInMenu(Menu $menu, string $id): ?MenuNode
    {
        if ($menu->id === $id) {
            return $menu;
        }

        foreach ($menu->items as $item) {
            if ($item instanceof Menu) {
                $found = $this->findInMenu($item, $id);
                if (!is_null($found)) {
                    return $found;
                }
            } elseif ($item->key() === $id) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @param callable(MenuNode): MenuNode $transform
     */
    private function replaceInMenu(Menu $menu, string $id, callable $transform): Menu
    {
        $items = [];
        foreach ($menu->items as $item) {
            if ($item instanceof Menu) {
                $items[] = $this->replaceInMenu($item, $id, $transform);
            } elseif ($item->key() === $id) {
                $items[] = $transform($item);
            } else {
                $items[] = $item;
            }
        }

        return new Menu($menu->title, $items, $menu->id, $menu->enabled);
    }
}
