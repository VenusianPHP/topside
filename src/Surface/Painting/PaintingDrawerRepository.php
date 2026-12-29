<?php

namespace Surface\Painting;

use Closure;
use Surface\Contracts\Painting\PaintingDrawer;

/**
 * The drawers by name. Topside holds none of its own: a package's provider registers its drawer
 * here, and config.painting.drawers names the provider so a painting thread or worker process
 * registers it too. A drawer given as a closure is made when a painter first asks for it, so a
 * side that never draws with it never makes it.
 */
class PaintingDrawerRepository
{
    /** @var array<string, PaintingDrawer|Closure(): PaintingDrawer> */
    private array $drawers = [];

    /**
     * @param PaintingDrawer|Closure(): PaintingDrawer $drawer
     */
    public function register(string $name, PaintingDrawer|Closure $drawer): static
    {
        $this->drawers[$name] = $drawer;

        return $this;
    }

    public function drawer(string $name): ?PaintingDrawer
    {
        $drawer = $this->drawers[$name] ?? null;

        if ($drawer instanceof Closure) {
            $drawer = $drawer();
            $this->drawers[$name] = $drawer;
        }

        return $drawer;
    }

    public function registered(string $name): bool
    {
        return isset($this->drawers[$name]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->drawers);
    }
}
