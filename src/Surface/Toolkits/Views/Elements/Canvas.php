<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use Surface\Contracts\Input\Key;
use Surface\Toolkits\UI\KeyboardFocus;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Toolkits\UI\TKCanvas;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

/**
 * A canvas hosting one drawing surface. A view keeps the surface and hands the same one on every
 * render; handing another builds a new canvas, since a canvas takes its surface when it is built.
 */
final class Canvas extends Element
{
    /** @var list<CanvasCursor> */
    private array $cursors = [];

    /** @var list<CanvasTooltip> */
    private array $tooltips = [];

    private bool $focusable = false;

    private bool $takesTab = false;

    private ?KeyboardFocus $focus = null;

    public function __construct(
        private ?DrawingSurface $surface = null,
    ) {}

    public static function make(?DrawingSurface $surface = null): self { return new self($surface); }

    /**
     * @param list<CanvasCursor> $cursors the pointer's look over rectangles of the canvas
     */
    public function cursors(array $cursors): self { $this->cursors = $cursors; return $this; }

    /**
     * @param list<CanvasTooltip> $tooltips the texts shown when the pointer rests over rectangles of the canvas
     */
    public function tooltips(array $tooltips): self { $this->tooltips = $tooltips; return $this; }

    /**
     * Whether the canvas takes the keyboard focus, from a click, from Tab and from the handle given to focus().
     */
    public function focusable(bool $focusable = true): self { $this->focusable = $focusable; return $this; }

    /**
     * Whether Tab and Shift-Tab are commands to the canvas instead of moving the focus on.
     */
    public function takesTab(bool $takes = true): self { $this->takesTab = $takes; return $this; }

    /**
     * @param KeyboardFocus|null $focus the view's hold on the canvas's keyboard focus, the same one on every render
     */
    public function focus(?KeyboardFocus $focus): self { $this->focus = $focus; return $this; }

    /**
     * @param Closure(int, int, float): void $handler called with the surface's width and height in pixels and its pixels per point
     */
    public function onAttached(Closure $handler): self { $this->handlers['attached'] = $handler; return $this; }

    /**
     * @param Closure(int, int, float): void $handler called with the surface's width and height in pixels and its pixels per point
     */
    public function onResized(Closure $handler): self { $this->handlers['resized'] = $handler; return $this; }

    /**
     * @param Closure(float, float, PointerButton, int, Modifiers): void $handler called with the position in points, the button, the click count and the modifiers
     */
    public function onPress(Closure $handler): self { $this->handlers['press'] = $handler; return $this; }

    /**
     * @param Closure(float, float, PointerButton, int, Modifiers): void $handler called with the position in points, the button, its press's click count and the modifiers
     */
    public function onRelease(Closure $handler): self { $this->handlers['release'] = $handler; return $this; }

    /**
     * @param Closure(float, float, list<PointerButton>, Modifiers): void $handler called with the position in points, the buttons held and the modifiers
     */
    public function onMove(Closure $handler): self { $this->handlers['move'] = $handler; return $this; }

    /**
     * @param Closure(float, float, Modifiers): void $handler called with the position in points and the modifiers
     */
    public function onEnter(Closure $handler): self { $this->handlers['enter'] = $handler; return $this; }

    /**
     * @param Closure(float, float, Modifiers): void $handler called with the position in points and the modifiers
     */
    public function onLeave(Closure $handler): self { $this->handlers['leave'] = $handler; return $this; }

    /**
     * @param Closure(float, float, bool, float, float, Modifiers): void $handler called with the distance across and down, whether it is in points, the position in points and the modifiers
     */
    public function onScroll(Closure $handler): self { $this->handlers['scroll'] = $handler; return $this; }

    /**
     * @param Closure(): void $handler
     */
    public function onFocus(Closure $handler): self { $this->handlers['focus'] = $handler; return $this; }

    /**
     * @param Closure(): void $handler
     */
    public function onBlur(Closure $handler): self { $this->handlers['blur'] = $handler; return $this; }

    /**
     * @param Closure(Key, Modifiers, bool): void $handler called with the key, the modifiers and whether the press repeats a key held down
     */
    public function onKeyPress(Closure $handler): self { $this->handlers['keyPress'] = $handler; return $this; }

    /**
     * @param Closure(Key, Modifiers): void $handler called with the key and the modifiers
     */
    public function onKeyRelease(Closure $handler): self { $this->handlers['keyRelease'] = $handler; return $this; }

    /**
     * @param Closure(string): void $handler called with the text
     */
    public function onText(Closure $handler): self { $this->handlers['text'] = $handler; return $this; }

    /**
     * @param Closure(TextCommand, ?TextMotion): void $handler called with the command and where it goes, null for one that goes nowhere
     */
    public function onCommand(Closure $handler): self { $this->handlers['command'] = $handler; return $this; }

    /**
     * The canvas listens only for the events the view handles, so the rest go on to what is around it. The
     * focus handle is bound last, since it may ask for the focus.
     */
    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);

        if ($primitive instanceof TKCanvas) {
            $primitive->listen(...array_filter(
                CanvasEvent::cases(),
                fn (CanvasEvent $event): bool => isset($this->handlers[$event->value]),
            ));
            $primitive->setCursors($this->cursors);
            $primitive->setTooltips($this->tooltips);
            $primitive->setFocusable($this->focusable);
            $primitive->setTakesTab($this->takesTab);
            $this->focus?->bind($primitive);
        }
    }

    public function kind(): string { return 'canvas'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->canvas($name, $this->surface); }

    public function sameShape(Element $other): bool
    {
        return $other instanceof self && $other->surface === $this->surface;
    }
}
