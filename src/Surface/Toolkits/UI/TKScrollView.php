<?php

namespace Surface\Toolkits\UI;

use Closure;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Mail\Views\ScrollViewMoved;
use Surface\Contracts\Toolkits\UI\TKScrollView as ScrollViewContract;

abstract class TKScrollView extends TKPrimitiveGroup implements ScrollViewContract
{
    protected bool $horizontal;

    protected bool $vertical;

    protected int $spacing = 0;

    /** @var array{0: int, 1: int} */
    protected array $offset = [0, 0];

    /** @var array{0: int, 1: int} */
    protected array $viewport = [0, 0];

    /** Scrolls once more as the window settles, while an offset asked for is not reached yet. */
    private ?Closure $settleHook = null;

    /** The log was told that the toolkit does not scroll the view from code. */
    private bool $refused = false;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        bool $horizontal = false,
        bool $vertical = true,
    ) {
        $this->horizontal = $horizontal;
        $this->vertical = $vertical;

        parent::__construct($name, $kit, $parent);
    }

    /**
     * Sets the space between the scrolled content's children. A toolkit whose scrolled content is
     * not a stack of its own leaves this as it is.
     */
    protected function applySpacing(int $spacing): void {}

    public function spacing(): int
    {
        return $this->spacing;
    }

    public function setSpacing(int $spacing): static
    {
        $this->guardLive();
        $spacing = max(0, $spacing);

        if ($this->spacing !== $spacing) {
            $this->spacing = $spacing;
            $this->quietly(fn () => $this->applySpacing($spacing));
        }

        return $this;
    }

    public function horizontal(): bool { return $this->horizontal; }

    public function vertical(): bool { return $this->vertical; }

    /**
     * @return array{0: int, 1: int}
     */
    public function offset(): array { return $this->offset; }

    /**
     * @return array{0: int, 1: int}
     */
    public function viewport(): array { return $this->viewport; }

    /**
     * Scrolls the library's view, held within its content, and answers the offset it came to. A toolkit that
     * cannot scroll from code leaves this as it is, and scrollTo() is refused.
     *
     * @return array{0: int, 1: int}|null
     */
    protected function applyOffset(int $x, int $y): ?array
    {
        return null;
    }

    /**
     * A view is often scrolled in the turn its content is built or grows, before the content is laid out.
     * One that stops short is scrolled once more when the window next settles.
     */
    public function scrollTo(int $x, int $y): static
    {
        $this->guardLive();
        $this->forgetWanted();
        $wanted = [
            $this->horizontal ? max(0, $x) : $this->offset[0],
            $this->vertical ? max(0, $y) : $this->offset[1],
        ];

        if (!$this->reach($wanted)) {
            $this->settleHook = function () use ($wanted): void {
                $this->forgetWanted();
                $this->reach($wanted);
            };
            $this->kit->onSettle($this->settleHook);
        }

        return $this;
    }

    public function remove(): void
    {
        $this->forgetWanted();

        parent::remove();
    }

    /**
     * @param array{0: int, 1: int} $wanted
     * @return bool false when the view stopped short of it
     */
    private function reach(array $wanted): bool
    {
        if ($wanted === $this->offset) {
            return true;
        }

        $landed = null;
        $this->quietly(function () use ($wanted, &$landed): void {
            $landed = $this->applyOffset(...$wanted);
        });

        if (is_null($landed)) {
            $this->refuse();

            return true;
        }

        $this->offset = $landed;

        return $landed === $wanted;
    }

    /**
     * Logged once for a view: one that follows another would be refused with every move.
     */
    private function refuse(): void
    {
        $bridge = $this->kit->bridge();

        if (!$this->refused && $bridge instanceof ToolkitLibraryConnectionBridge) {
            $bridge->logFailure("Scroll view [{$this->path()}] did not scroll: its toolkit does not scroll it from code.");
        }

        $this->refused = true;
    }

    private function forgetWanted(): void
    {
        if (!is_null($this->settleHook)) {
            $this->kit->forgetSettle($this->settleHook);
            $this->settleHook = null;
        }
    }

    /**
     * The library reports where the view is scrolled to and how much of it is seen. While PHP changes the
     * view, only a change of what is seen is posted: that is the layout's doing, and a view may size its
     * content by it.
     */
    protected function scrolled(int $x, int $y, int $width, int $height): void
    {
        $moved = [$x, $y] !== $this->offset;
        $resized = [$width, $height] !== $this->viewport;
        $this->offset = [$x, $y];
        $this->viewport = [$width, $height];

        if ($moved && !$this->isQuiet()) {
            $this->forgetWanted();
        }

        if (!$this->isRemoved() && ($resized || !$this->isQuiet())) {
            $this->kit->postLatest(
                $this->uuid(),
                new ScrollViewMoved($this->kit->name(), $this->path(), $this->uuid(), $x, $y, $width, $height),
            );
        }
    }
}
