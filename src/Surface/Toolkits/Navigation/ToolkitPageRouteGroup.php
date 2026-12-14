<?php

namespace Surface\Toolkits\Navigation;

use Closure;

final class ToolkitPageRouteGroup
{
    /** @var list<string|Closure> */
    protected array $middleware = [];

    /**
     * @param string|Closure|list<string|Closure> ...$middleware
     */
    public function middleware(string|Closure|array ...$middleware): static
    {
        array_push($this->middleware, ...ToolkitPageRoute::flatten($middleware));

        return $this;
    }

    public function group(Closure $routes): void
    {
        ToolkitPageRoute::grouped($this->middleware, $routes);
    }
}
