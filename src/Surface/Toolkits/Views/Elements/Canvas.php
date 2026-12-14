<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

/**
 * A canvas hosting one drawing surface. A view keeps the surface and hands the same one on every
 * render; handing another builds a new canvas, since a canvas takes its surface when it is built.
 */
final class Canvas extends Element
{
    public function __construct(
        private ?DrawingSurface $surface = null,
    ) {}

    public static function make(?DrawingSurface $surface = null): self { return new self($surface); }

    /**
     * @param Closure(int, int, float): void $handler called with the surface's width and height in pixels and its pixels per point
     */
    public function onAttached(Closure $handler): self { $this->handlers['attached'] = $handler; return $this; }

    /**
     * @param Closure(int, int, float): void $handler called with the surface's width and height in pixels and its pixels per point
     */
    public function onResized(Closure $handler): self { $this->handlers['resized'] = $handler; return $this; }

    public function kind(): string { return 'canvas'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->canvas($name, $this->surface); }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->surface === $this->surface;
    }
}
