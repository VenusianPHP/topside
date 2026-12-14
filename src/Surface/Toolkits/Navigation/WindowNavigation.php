<?php

namespace Surface\Toolkits\Navigation;

use Closure;
use Voyager\Pipeline\Pipeline;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\Exceptions\ViewException;
use Surface\Toolkits\Navigation\ToolkitPageRoute as Route;

/**
 * One window's navigation: its route history, the view on screen and the Kit it mounts into.
 *
 * The Navigator makes one for each window attached to it. A view mounted here is handed this object,
 * so a component that navigates stays in the window it is in.
 */
class WindowNavigation
{
    protected ?string $current = null;

    /** @var array<array-key, mixed> */
    protected array $currentArgs = [];

    /** @var list<array{0: string, 1: array<array-key, mixed>}> */
    protected array $back = [];

    /** @var list<array{0: string, 1: array<array-key, mixed>}> */
    protected array $forward = [];

    protected ?MountedView $mountedView = null;

    public function __construct(
        protected Kit $kit,
        protected Navigator $navigator,
        protected FrameworkCore $app,
    ) {}

    public function name(): string
    {
        return $this->kit->name();
    }

    public function kit(): Kit
    {
        return $this->kit;
    }

    public function mountedView(): ?MountedView
    {
        return $this->mountedView;
    }

    /**
     * @param array<array-key, mixed> $args
     */
    public function go(string $name, array $args = []): void
    {
        Route::find($name);

        if (!is_null($this->current) && $name !== $this->current) {
            $this->back[] = [$this->current, $this->currentArgs];
            $this->forward = [];
        }

        $this->open($name, $args);
    }

    public function back(): void
    {
        if ($entry = array_pop($this->back)) {
            $this->forward[] = [$this->current, $this->currentArgs];
            $this->open(...$entry);
        }
    }

    public function forward(): void
    {
        if ($entry = array_pop($this->forward)) {
            $this->back[] = [$this->current, $this->currentArgs];
            $this->open(...$entry);
        }
    }

    public function canGoBack(): bool
    {
        return $this->back !== [];
    }

    public function canGoForward(): bool
    {
        return $this->forward !== [];
    }

    public function current(): ?string
    {
        return $this->current;
    }

    /**
     * Sets the controller's step-3 page menu until the window navigates to another route.
     *
     * @param string|MenuBar|Closure(MenuBar): MenuBar $menu
     */
    public function setPageMenu(string|MenuBar|Closure $menu): void
    {
        $this->kit->bridge()->menuCoordinator()->setPageMenu($this->kit->name(), $menu);
    }

    /**
     * Mounts a Component (class-string, instance, or Sharp view name) into the Kit's root content slot.
     *
     * @param array<string, mixed> $props
     */
    public function render(string|Component $view, array $props = []): MountedView
    {
        $component = $this->resolveComponent($view, $props);

        $content = $this->kit->content();
        $root = $content instanceof TKColumn ? $content : $this->kit->column('root');

        if (!is_null($this->mountedView) && $this->mountedView->isMounted()) {
            $this->mountedView->unmount();
        }

        $mounted = null;
        $refresh = function () use (&$mounted): void {
            if (!is_null($mounted) && $mounted->isMounted()) {
                $mounted->render();
                $this->kit->bridge()->menuCoordinator()->refreshView($this->kit->name());
            }
        };

        $mount = new Mount(
            kit: $this->kit,
            navigator: $this,
            refresh: $refresh,
        );

        $mounted = new MountedView($component, $root, $mount, $this->app);
        $this->mountedView = $mounted;
        $mounted->render();

        $this->kit->bridge()->menuCoordinator()->setView($this->kit->name(), $component);

        return $mounted;
    }

    /**
     * @param array<array-key, mixed> $args
     */
    protected function open(string $name, array $args): void
    {
        $route = Route::named($name);
        [$controller, $action] = Route::find($name);
        [$this->current, $this->currentArgs] = [$name, $args];

        $this->navigator->opening($this->kit->name(), function () use ($name, $args, $route, $controller, $action): void {
            $this->kit->bridge()->menuCoordinator()->navigating(
                $this->kit->name(),
                $route->menuGiven(),
                function () use ($name, $args, $route, $controller, $action): void {
                    (new Pipeline($this->app))
                        ->send(new Visit($name, $args, $this->navigator))
                        ->through($route->middlewareGiven())
                        ->then(function (Visit $visit) use ($controller, $action): mixed {
                            return $this->app->make($controller)->{$action}(...$visit->args);
                        });
                },
            );
        });
    }

    /**
     * @param array<string, mixed> $props
     */
    protected function resolveComponent(string|Component $view, array $props): Component
    {
        if ($view instanceof Component) {
            return $props === [] ? $view : $view->assign($props);
        }

        if (class_exists($view) && is_subclass_of($view, Component::class)) {
            /** @var Component $instance */
            $instance = $this->app->make($view);

            return $props === [] ? $instance : $instance->assign($props);
        }

        if ($this->app->has(Sharp::class)) {
            $class = $this->app->make(Sharp::class)->view($view);
            /** @var Component $instance */
            $instance = $this->app->make($class);

            return $props === [] ? $instance : $instance->assign($props);
        }

        throw new ViewException("Could not resolve view [{$view}]: not a Component class and Sharp is not bound.");
    }
}
