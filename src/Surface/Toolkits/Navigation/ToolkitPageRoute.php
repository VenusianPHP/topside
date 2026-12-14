<?php

namespace Surface\Toolkits\Navigation;

use Closure;
use BadMethodCallException;
use InvalidArgumentException;
use Surface\Toolkits\Menus\MenuBar;

/**
 * A route that Navigator opens.
 *
 * @method static ToolkitPageRouteGroup middleware(string|Closure|array ...$middleware)
 */
class ToolkitPageRoute
{
    /** @var array<string, static> */
    protected static array $routes = [];

    /** @var list<list<string|Closure>> */
    protected static array $groups = [];

    protected string|MenuBar|Closure|null $menu = null;

    /** @var list<string|Closure> */
    protected array $middleware = [];

    /**
     * @param array{0: class-string, 1: string} $action
     */
    final protected function __construct(
        protected readonly array $action,
    ) {}

    /**
     * @param array{0: class-string, 1: string} $action
     */
    public static function get(string $name, array $action): static
    {
        $route = static::$routes[$name] = new static($action);
        $route->middleware = static::$groups === [] ? [] : array_merge(...static::$groups);

        return $route;
    }

    /**
     * @return array{0: class-string, 1: string}
     */
    public static function find(string $name): array
    {
        return static::named($name)->action;
    }

    public static function named(string $name): static
    {
        return static::$routes[$name] ?? throw new InvalidArgumentException("No route named [{$name}].");
    }

    public static function clear(): void
    {
        static::$routes = [];
        static::$groups = [];
    }

    /**
     * @param string|MenuBar|Closure(MenuBar): MenuBar $menu
     */
    public function menu(string|MenuBar|Closure $menu): static
    {
        $this->menu = $menu;

        return $this;
    }

    public function menuGiven(): string|MenuBar|Closure|null
    {
        return $this->menu;
    }

    /**
     * @return list<string|Closure>
     */
    public function middlewareGiven(): array
    {
        return $this->middleware;
    }

    public function __call(string $method, array $arguments): static
    {
        if ($method !== 'middleware') {
            throw new BadMethodCallException(sprintf('Call to undefined method %s::%s()', static::class, $method));
        }

        array_push($this->middleware, ...static::flatten($arguments));

        return $this;
    }

    public static function __callStatic(string $method, array $arguments): ToolkitPageRouteGroup
    {
        if ($method !== 'middleware') {
            throw new BadMethodCallException(sprintf('Call to undefined method %s::%s()', static::class, $method));
        }

        return (new ToolkitPageRouteGroup())->middleware(...$arguments);
    }

    /**
     * @internal
     * @param list<string|Closure> $middleware
     */
    public static function grouped(array $middleware, Closure $routes): void
    {
        static::$groups[] = $middleware;
        try {
            $routes();
        } finally {
            array_pop(static::$groups);
        }
    }

    /**
     * @internal
     * @param array<string|Closure|list<string|Closure>> $given
     * @return list<string|Closure>
     */
    public static function flatten(array $given): array
    {
        $middleware = [];
        foreach ($given as $each) {
            array_push($middleware, ...(is_array($each) ? array_values($each) : [$each]));
        }

        return $middleware;
    }
}
