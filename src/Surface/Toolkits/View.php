<?php

namespace Surface\Toolkits;

use Voyager\Contracts\Core\FrameworkCore;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Contracts\Toolkits\Exceptions\ViewException;

/**
 * Puts a view on screen from a controller or a middleware: View::render('settings.index', [...]).
 *
 * With no window named, the view goes to the window whose route is opening, so a controller renders
 * into the window that was navigated; outside a route's opening it goes to the primary window.
 */
class View
{
    private static ?FrameworkCore $app = null;

    /**
     * Gives the application whose Navigator every call here reaches.
     */
    public static function serve(FrameworkCore $app): void
    {
        self::$app = $app;
    }

    /**
     * Mounts a Component (class-string, instance, or Sharp view name) into a window's root content slot.
     *
     * @param array<string, mixed> $props
     */
    public static function render(string|Component $view, array $props = [], ?string $window = null): MountedView
    {
        return self::navigator()->render($view, $props, $window);
    }

    protected static function navigator(): Navigator
    {
        if (is_null(self::$app)) {
            throw new ViewException('No application serves views: the toolkits provider has not registered.');
        }

        return self::$app->make(Navigator::class);
    }
}
