<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Graphics\DrawList;
use Surface\Contracts\Toolkits\UI\TKCanvas;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

/**
 * A canvas: a rectangle that shows a draw list. The canvas draws the list itself, when it is first shown and whenever
 * its size or scale changes; a view that changes the list between renders is drawn again once per render, and a list
 * that did not change is not drawn again.
 *
 *     <Canvas :shows="$sky" engine="a-name" fill />
 *
 * A canvas given no list is an empty view.
 */
class Canvas extends Element
{
    private ?DrawList $list = null;

    /** What the list's revision was when this element was made: the list may change before the next render compares them. */
    private int $revision = 0;

    final public function __construct() {}

    public static function make(?DrawList $shows = null): static
    {
        $canvas = new static();
        $canvas->list = $shows;
        $canvas->revision = $shows?->revision() ?? 0;

        return $canvas;
    }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->canvas($name);
    }

    public function kind(): string
    {
        return 'canvas';
    }

    /**
     * The engine that draws the list; null is the engine the application is configured with.
     */
    public function engine(?string $engine): static
    {
        return $this->set('engine', $engine);
    }

    /**
     * The list is kept apart from the properties, which are compared by their contents: two lists of one shape are still
     * two lists. What is compared is which list it is, and how many times it changed.
     *
     * @return array<string, mixed>
     */
    protected function made(): array
    {
        return ['picture' => [is_null($this->list) ? 0 : spl_object_id($this->list), $this->revision]];
    }

    /**
     * A canvas just built shows nothing, so the first render shows the list.
     */
    protected function initial(string $prop): mixed
    {
        return $prop === 'picture' ? [0, 0] : parent::initial($prop);
    }

    protected function valueOf(string $prop): mixed
    {
        return $prop === 'picture' ? $this->made()['picture'] : parent::valueOf($prop);
    }

    protected function setters(): array
    {
        return parent::setters() + [
            'engine' => static fn (TKCanvas $p, ?string $engine) => $p->setEngine($engine),
            'picture' => fn (TKCanvas $p) => ! is_null($this->list) && $p->shown() === $this->list ? $p->redraw() : $p->setShown($this->list),
        ];
    }

    protected function defaults(): array
    {
        return parent::defaults() + ['engine' => null];
    }
}
