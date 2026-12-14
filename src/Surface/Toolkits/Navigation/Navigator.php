<?php

namespace Surface\Toolkits\Navigation;

use Closure;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Contracts\Toolkits\Exceptions\ToolkitException;

/**
 * The application's navigator: one for every window attached to it.
 *
 * Each call takes the name of the window it navigates. With none given it is the window whose route
 * is opening right now, so a controller or a middleware renders into the window that was navigated;
 * outside a route's opening it is the primary window.
 */
class Navigator
{
    /** @var array<string, WindowNavigation> */
    protected array $windows = [];

    /** @var list<string> the windows whose routes are opening, innermost last */
    protected array $opening = [];

    public function __construct(
        protected FrameworkCore $app,
        protected string $primary = 'main',
    ) {}

    /**
     * Gives a window's Kit its navigation. Asking again for the same Kit hands back the one it has; a
     * new Kit under a name already attached starts that window's navigation over.
     */
    public function attach(Kit $kit): WindowNavigation
    {
        $name = $kit->name();
        $attached = $this->windows[$name] ?? null;

        if (is_null($attached) || $attached->kit() !== $kit) {
            $attached = $this->windows[$name] = new WindowNavigation($kit, $this, $this->app);

            $kit->window()->beforeClose(function () use ($name, $attached): void {
                if (($this->windows[$name] ?? null) === $attached) {
                    $this->forget($name);
                }
            });
        }

        return $attached;
    }

    /**
     * Drops a window's navigation: its history and the view it had on screen.
     */
    public function forget(string $window): void
    {
        unset($this->windows[$window]);
    }

    public function attached(?string $window = null): bool
    {
        return isset($this->windows[$this->resolve($window)]);
    }

    /**
     * One window's navigation.
     *
     * @throws ToolkitException when no window of that name is attached
     */
    public function window(?string $window = null): WindowNavigation
    {
        $name = $this->resolve($window);

        return $this->windows[$name] ?? throw new ToolkitException("No window named [{$name}] is attached to the navigator.");
    }

    public function kit(?string $window = null): Kit
    {
        return $this->window($window)->kit();
    }

    /**
     * The view a window has on screen; null when it has none or the window is not attached.
     */
    public function mountedView(?string $window = null): ?MountedView
    {
        return ($this->windows[$this->resolve($window)] ?? null)?->mountedView();
    }

    /**
     * @param array<array-key, mixed> $args
     */
    public function go(string $name, array $args = [], ?string $window = null): void
    {
        $this->window($window)->go($name, $args);
    }

    public function back(?string $window = null): void
    {
        $this->window($window)->back();
    }

    public function forward(?string $window = null): void
    {
        $this->window($window)->forward();
    }

    public function canGoBack(?string $window = null): bool
    {
        return $this->window($window)->canGoBack();
    }

    public function canGoForward(?string $window = null): bool
    {
        return $this->window($window)->canGoForward();
    }

    public function current(?string $window = null): ?string
    {
        return $this->window($window)->current();
    }

    /**
     * Sets the controller's step-3 page menu until the window navigates to another route.
     *
     * @param string|MenuBar|Closure(MenuBar): MenuBar $menu
     */
    public function setPageMenu(string|MenuBar|Closure $menu, ?string $window = null): void
    {
        $this->window($window)->setPageMenu($menu);
    }

    /**
     * Mounts a Component (class-string, instance, or Sharp view name) into a window's root content slot.
     *
     * @param array<string, mixed> $props
     */
    public function render(string|Component $view, array $props = [], ?string $window = null): MountedView
    {
        return $this->window($window)->render($view, $props);
    }

    /**
     * Runs a window's route opening, during which a call that names no window means this one.
     *
     * @internal
     */
    public function opening(string $window, Closure $open): void
    {
        $this->opening[] = $window;

        try {
            $open();
        } finally {
            array_pop($this->opening);
        }
    }

    /**
     * The window a call means: the one named, else the one whose route is opening, else the primary.
     */
    protected function resolve(?string $window): string
    {
        return $window ?? ($this->opening === [] ? $this->primary : $this->opening[array_key_last($this->opening)]);
    }
}
