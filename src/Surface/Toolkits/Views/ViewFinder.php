<?php

namespace Surface\Toolkits\Views;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Toolkits\Exceptions\ViewException;

/**
 * Makes the Component a view is named by: its class, its Sharp name, or the object itself.
 */
final class ViewFinder
{
    public function __construct(
        private readonly FrameworkCore $app,
    ) {}

    /**
     * @param array<string, mixed> $props
     */
    public function component(string|object $view, array $props = []): Component
    {
        $component = match (true) {
            $view instanceof Component => $view,
            is_object($view) => throw new ViewException('Could not resolve view ['.$view::class.']: not a Component.'),
            is_subclass_of($view, Component::class) => $this->app->make($view),
            $this->app->has(Sharp::class) => $this->app->make($this->app->make(Sharp::class)->view($view)),
            default => throw new ViewException("Could not resolve view [{$view}]: not a Component class and Sharp is not bound."),
        };

        return $props === [] ? $component : $component->assign($props);
    }
}
