<?php

namespace Surface\Toolkits\Menus;

use Closure;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Kit;
use Surface\Toolkits\ToolkitMailbox;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Toolkits\Views\Component;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Windowing\WindowMode;
use Surface\Contracts\Windowing\ChangesWindowMode;
use Surface\Contracts\Toolkits\Exceptions\MenuException;
use Surface\Toolkits\UI\TKPrimitive as Primitive;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\Mail\QuitRequested;
use Surface\Contracts\Toolkits\Mail\Menus\MenuMail;
use Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemToggled;
use Surface\Contracts\Toolkits\Mail\Menus\MenuOptionChosen;

/**
 * Process-level menu coordinator for a ToolkitBridge.
 *
 * Reads default and aliased menu bars from FrameworkCore $app['config'],
 * resolves per-window menu bars in four layered steps (window -> route -> page -> view),
 * handles macOS focus-swapping + unfocused default fallback vs Linux per-window bars,
 * and delivers mail-only menu actions. It keeps the context menu that is open as well, whose items
 * post the same mail.
 */
class MenuCoordinator
{
    protected bool $mac;

    /**
     * @var array<string, array{
     *     kit: Kit,
     *     source: ?MenuBar,
     *     route: string|MenuBar|Closure|null,
     *     page: string|MenuBar|Closure|null,
     *     view: ?Component,
     *     held: int,
     *     bar: ?MenuBar,
     *     native: ?NativeMenuBar
     * }>
     */
    protected array $windows = [];

    protected ?string $focused = null;

    protected ?MenuBar $unfocusedBar = null;

    protected ?NativeMenuBar $unfocusedNative = null;

    protected ?string $shownWindow = null;

    protected bool $showingUnfocused = false;

    /** The context menu that is open, or about to be. */
    protected ?ContextMenu $contextMenu = null;

    /** @var array<string, true> the reasons a context menu was refused for that have been logged */
    protected array $refusedContextMenus = [];

    public function __construct(
        protected FrameworkCore $app,
        protected ToolkitLibraryConnectionBridge $bridge,
        protected ToolkitMailbox $mailbox,
        ?bool $mac = null,
    ) {
        $this->mac = $mac ?? PHP_OS_FAMILY === 'Darwin';
    }

    public function isMac(): bool
    {
        return $this->mac;
    }

    public function defaultBar(): ?MenuBar
    {
        $configured = $this->app['config']['ui-toolkits.menus.default'] ?? null;

        if (is_null($configured)) {
            return null;
        }

        if (!$configured instanceof MenuBar) {
            throw new MenuException(
                'Config [ui-toolkits.menus.default] must be a MenuBar or null; got '.get_debug_type($configured).'.',
            );
        }

        return $configured;
    }

    public function alias(string $name): MenuBar
    {
        $aliases = $this->app['config']['ui-toolkits.menus.aliases'] ?? [];

        if (!is_array($aliases) || !array_key_exists($name, $aliases)) {
            throw new MenuException("No menu alias named [{$name}] is defined in ui-toolkits.menus.aliases.");
        }

        $bar = $aliases[$name];

        if (!$bar instanceof MenuBar) {
            throw new MenuException(
                "Menu alias [{$name}] must be a MenuBar; got ".get_debug_type($bar).'.',
            );
        }

        return $bar;
    }

    public function attach(Kit $kit): void
    {
        $name = $kit->name();
        $default = $this->defaultBar();
        $native = $this->bridge->makeMenuBar($kit->window());

        $this->windows[$name] = [
            'kit' => $kit,
            'source' => $default,
            'route' => null,
            'page' => null,
            'view' => null,
            'held' => 0,
            'bar' => $default,
            'native' => $native,
        ];

        if ($this->mac) {
            $this->ensureUnfocusedFallback($default);
        }

        if (!is_null($default)) {
            $this->syncWindow($name);
        }

        if (!$this->mac) {
            $this->displayWindow($name);
        } elseif ($this->focused === $name) {
            $this->displayWindow($name);
        } elseif (is_null($this->focused) && !is_null($this->unfocusedBar)) {
            $this->displayUnfocused();
        }
    }

    public function setMenu(Kit $kit, string|MenuBar $menu): void
    {
        $name = $kit->name();

        if (!isset($this->windows[$name])) {
            throw new MenuException("Window [{$name}] is not attached to the menu coordinator.");
        }

        $this->windows[$name]['source'] = is_string($menu) ? $this->alias($menu) : $menu;
        $this->recompute($name);
    }

    /**
     * Runs a route transition while holding menu rebuilds so the window's layered bar
     * (window -> route -> page -> view) is synced and displayed once on completion.
     *
     * @param string|MenuBar|Closure(MenuBar): MenuBar|null $routeMenu
     */
    public function navigating(string $window, string|MenuBar|Closure|null $routeMenu, Closure $open): void
    {
        if (!isset($this->windows[$window])) {
            $open();

            return;
        }

        $this->windows[$window]['route'] = $routeMenu;
        $this->windows[$window]['page'] = null;
        $this->windows[$window]['held']++;

        try {
            $open();
        } finally {
            if (isset($this->windows[$window])) {
                $this->windows[$window]['held'] = max(0, $this->windows[$window]['held'] - 1);
            }
        }

        $this->recompute($window);
    }

    /**
     * Step 3: sets the controller's page menu for the current route.
     *
     * @param string|MenuBar|Closure(MenuBar): MenuBar|null $menu
     */
    public function setPageMenu(string $window, string|MenuBar|Closure|null $menu): void
    {
        if (!isset($this->windows[$window])) {
            return;
        }

        $this->windows[$window]['page'] = $menu;
        $this->recompute($window);
    }

    /**
     * Step 4: records the active view on screen and applies its menu() overlay.
     */
    public function setView(string $window, ?Component $view): void
    {
        if (!isset($this->windows[$window])) {
            return;
        }

        $this->windows[$window]['view'] = $view;
        $this->recompute($window);
    }

    public function refreshView(string $window): void
    {
        $this->recompute($window);
    }

    public function gainedFocus(Kit $kit): void
    {
        $name = $kit->name();

        if (!isset($this->windows[$name])) {
            return;
        }

        $this->focused = $name;

        if ($this->mac) {
            $this->displayWindow($name);
        }
    }

    public function lostFocus(Kit $kit): void
    {
        if ($this->focused !== $kit->name()) {
            return;
        }

        $this->focused = null;

        if ($this->mac) {
            $this->displayUnfocused();
        }
    }

    public function detach(Kit $kit): void
    {
        $name = $kit->name();

        if (!isset($this->windows[$name])) {
            return;
        }

        $native = $this->windows[$name]['native'];
        unset($this->windows[$name]);

        $native?->release();

        if ($this->focused === $name) {
            $this->focused = null;

            if ($this->mac) {
                $this->displayUnfocused();
            }
        }
    }

    public function menuFor(string $window): ?MenuBar
    {
        return $this->windows[$window]['bar'] ?? null;
    }

    public function focusedWindow(): ?string
    {
        return $this->focused;
    }

    public function shownWindow(): ?string
    {
        return $this->shownWindow;
    }

    public function isShowingUnfocused(): bool
    {
        return $this->showingUnfocused;
    }

    public function activeBar(): ?MenuBar
    {
        if ($this->mac && $this->showingUnfocused) {
            return $this->unfocusedBar;
        }

        if (!is_null($this->shownWindow)) {
            return $this->windows[$this->shownWindow]['bar'] ?? null;
        }

        return null;
    }

    /**
     * Handles an interactive menu item activation and posts the corresponding mail to ToolkitMailbox.
     */
    public function activate(?string $window, string $id, bool|string|null $value = null): void
    {
        $bar = is_null($window)
            ? $this->unfocusedBar
            : ($this->windows[$window]['bar'] ?? null);

        if (is_null($bar)) {
            return;
        }

        $mail = $this->chosen($bar, $window, $id, $value);

        if ($mail instanceof MenuItemToggled) {
            $this->updateBarState($window, $bar->withToggleState($mail->id, $mail->checked));
        } elseif ($mail instanceof MenuOptionChosen) {
            $this->updateBarState($window, $bar->withChoiceState($mail->id, $mail->option));
        }

        if (!is_null($mail)) {
            $this->mailbox->post($mail);
        }
    }

    /**
     * Has the toolkit open a context menu, and answers it once it has closed. One is open at a time, over
     * all the toolkit's windows: the one before closes, answered with nothing chosen.
     */
    public function openContextMenu(ContextMenu $menu): void
    {
        $before = $this->contextMenu;
        $this->contextMenu = null;
        $refusal = match (true) {
            $menu->on->isRemoved() => 'the primitive has been removed',
            !$menu->hasItems($this->mac) => 'it has no item to show',
            default => null,
        };

        if (!is_null($before)) {
            $this->bridge->api()->closeContextMenu();
        }

        if (is_null($refusal)) {
            $this->contextMenu = $menu;
            $opened = $this->bridge->api()->showContextMenu($menu->on, $menu->menu, $menu->x, $menu->y, function (?string $id, ?string $option = null) use ($menu): void {
                // One that was replaced, or whose primitive went, has been dealt with already.
                if ($this->contextMenu === $menu) {
                    $this->contextMenu = null;
                    $this->answerContextMenu($menu, $id, $option);
                }
            });

            if (!$opened) {
                $this->contextMenu = null;
                $refusal = 'the toolkit has none';
            }
        }

        if (!is_null($before)) {
            $this->answerContextMenu($before);
        }

        if (!is_null($refusal)) {
            $this->refuseContextMenu($menu, $refusal);
        }
    }

    /**
     * Closes the context menu open on a primitive that is being removed. Nothing is said: the program did it.
     */
    public function dropContextMenu(TKPrimitive $on): void
    {
        if ($this->contextMenu?->on === $on) {
            $this->contextMenu = null;
            $this->bridge->api()->closeContextMenu();
        }
    }

    /**
     * Logs why a context menu did not open, each reason once, since a person may click as often as they
     * like, and answers it with nothing chosen.
     */
    protected function refuseContextMenu(ContextMenu $menu, string $refusal): void
    {
        if (!isset($this->refusedContextMenus[$refusal])) {
            $this->refusedContextMenus[$refusal] = true;
            $this->bridge->logFailure("Toolkit [{$this->bridge->toolkit()}] opened no context menu on [{$menu->on->path()}]: {$refusal}.");
        }

        $this->answerContextMenu($menu);
    }

    /**
     * Posts the mail of the item chosen and then that the menu closed, and tells who asked for it.
     */
    protected function answerContextMenu(ContextMenu $menu, ?string $id = null, ?string $option = null): void
    {
        $window = $menu->kit->name();

        // Opened again on the same primitive, it is the new menu that has the buttons held on it.
        if ($menu->on instanceof Primitive && !$menu->on->isRemoved() && ($this->contextMenu?->on !== $menu->on)) {
            $menu->on->contextMenuEnded($menu->x, $menu->y);
        }

        $mail = is_null($id) ? null : $this->chosen(MenuBar::make($menu->menu), $window, $id, $option);

        if (!is_null($mail)) {
            $this->mailbox->post($mail);
        }

        $closed = new ContextMenuClosed($window, $menu->on->path(), $menu->on->uuid(), is_null($mail) ? null : $id, match (true) {
            $mail instanceof MenuItemToggled => $mail->checked,
            $mail instanceof MenuOptionChosen => $mail->option,
            default => null,
        });
        $this->mailbox->post($closed);

        if (!is_null($menu->answered)) {
            ($menu->answered)($closed);
        }
    }

    /**
     * The mail an activated item posts, and the about panel for one that shows it. Null for an item that is
     * not there, is disabled, or was given an option it does not have.
     */
    protected function chosen(MenuBar $bar, ?string $window, string $id, bool|string|null $value): MenuMail|QuitRequested|null
    {
        $node = $this->isNodeEnabled($bar, $id) ? $bar->findById($id) : null;

        if ($node instanceof About && isset($this->windows[$window ?? ''])) {
            $this->bridge->api()->showAboutPanel($this->windows[$window]['kit']->window(), $node->name, $node->version);
        }

        // The standard full screen item takes its window into the library's full screen, and back out of it.
        if (($node instanceof StandardItem) && ($node->standard === StandardKind::FULLSCREEN) && isset($this->windows[$window ?? ''])) {
            $native = $this->windows[$window]['kit']->window();

            if ($native instanceof ChangesWindowMode) {
                $native->setMode(($native->mode() === WindowMode::FULL_SCREEN) ? WindowMode::WINDOWED : WindowMode::FULL_SCREEN);
            }
        }

        return match (true) {
            $node instanceof StandardItem && $node->standard === StandardKind::QUIT => new QuitRequested($window),
            $node instanceof About, $node instanceof StandardItem, $node instanceof Item => new MenuItemClicked($window ?? '', $node->id),
            $node instanceof Toggle => new MenuItemToggled($window ?? '', $node->id, is_bool($value) ? $value : !$node->checked),
            $node instanceof Choice && is_string($value) && array_key_exists($value, $node->options) => new MenuOptionChosen($window ?? '', $node->id, $value),
            default => null,
        };
    }

    protected function recompute(string $name): void
    {
        if (!isset($this->windows[$name]) || $this->windows[$name]['held'] > 0) {
            return;
        }

        $entry = $this->windows[$name];
        $bar = $entry['source'];
        $bar = $this->applyStep($bar, $entry['route'], "route menu");
        $bar = $this->applyStep($bar, $entry['page'], "page menu");

        if (!is_null($entry['view'])) {
            $given = $bar ?? MenuBar::make();
            $changed = $entry['view']->menu($given);
            $bar = $changed === $given ? $bar : $changed;
        }

        $this->windows[$name]['bar'] = $bar;

        if (!is_null($bar)) {
            $this->syncWindow($name);
        }

        if (!$this->mac || $this->focused === $name) {
            $this->displayWindow($name);
        }
    }

    /**
     * @param string|MenuBar|Closure(MenuBar): MenuBar|null $step
     */
    protected function applyStep(?MenuBar $bar, string|MenuBar|Closure|null $step, string $what): ?MenuBar
    {
        if (is_null($step)) {
            return $bar;
        }

        if ($step instanceof MenuBar) {
            return $step;
        }

        if (is_string($step)) {
            return $this->alias($step);
        }

        $given = $bar ?? MenuBar::make();
        $changed = $step($given);

        if (!$changed instanceof MenuBar) {
            throw new MenuException("Closure for {$what} must return a MenuBar; got ".get_debug_type($changed).'.');
        }

        return $changed === $given ? $bar : $changed;
    }

    protected function ensureUnfocusedFallback(?MenuBar $default): void
    {
        if (!is_null($this->unfocusedBar) || is_null($default)) {
            return;
        }

        $this->unfocusedBar = $default;
        $this->unfocusedNative = $this->bridge->makeMenuBar(null);
        $this->unfocusedNative?->sync(
            $this->unfocusedBar,
            $this->mac,
            function (string $id, bool|string|null $value = null): void {
                $this->activate(null, $id, $value);
            },
        );
    }

    protected function syncWindow(string $name): void
    {
        $entry = $this->windows[$name] ?? null;
        if (is_null($entry) || is_null($entry['bar']) || is_null($entry['native'])) {
            return;
        }

        $appName = (string) ($this->app['config']['app.name'] ?? 'Application');
        $resolved = $entry['bar']->forPlatform($this->mac, $appName);

        $entry['native']->sync(
            $resolved,
            $this->mac,
            function (string $id, bool|string|null $value = null) use ($name): void {
                $this->activate($name, $id, $value);
            },
        );
    }

    protected function displayWindow(string $name): void
    {
        $entry = $this->windows[$name] ?? null;
        if (is_null($entry)) {
            return;
        }

        $this->shownWindow = $name;
        $this->showingUnfocused = false;
        $entry['native']?->show();
    }

    protected function displayUnfocused(): void
    {
        $this->shownWindow = null;
        $this->showingUnfocused = !is_null($this->unfocusedBar);
        $this->unfocusedNative?->show();
    }

    protected function updateBarState(?string $window, MenuBar $updated): void
    {
        if (is_null($window)) {
            $this->unfocusedBar = $updated;
            $this->unfocusedNative?->sync(
                $updated,
                $this->mac,
                function (string $id, bool|string|null $value = null): void {
                    $this->activate(null, $id, $value);
                },
            );

            return;
        }

        if (!isset($this->windows[$window])) {
            return;
        }

        $this->windows[$window]['bar'] = $updated;
        $this->syncWindow($window);
    }

    protected function isNodeEnabled(MenuBar $bar, string $id): bool
    {
        foreach ($bar->menus() as $menu) {
            $result = $this->findEnabledInMenu($menu, $id, true);
            if (!is_null($result)) {
                return $result;
            }
        }

        return false;
    }

    protected function findEnabledInMenu(Menu $menu, string $id, bool $ancestorsEnabled): ?bool
    {
        $menuEnabled = $ancestorsEnabled && $menu->enabled;

        if ($menu->id === $id) {
            return $menuEnabled;
        }

        foreach ($menu->items as $item) {
            if ($item instanceof Menu) {
                $found = $this->findEnabledInMenu($item, $id, $menuEnabled);
                if (!is_null($found)) {
                    return $found;
                }
            } elseif ($item->key() === $id) {
                $selfEnabled = match (true) {
                    $item instanceof Item,
                    $item instanceof Toggle,
                    $item instanceof Choice,
                    $item instanceof About,
                    $item instanceof StandardItem => $item->enabled,
                    default => true,
                };

                return $menuEnabled && $selfEnabled;
            }
        }

        return null;
    }
}
