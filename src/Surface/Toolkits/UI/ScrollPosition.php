<?php

namespace Surface\Toolkits\UI;

use WeakReference;
use Surface\Contracts\Toolkits\UI\TKScrollView;

/**
 * A view's hold on where one of its scroll views is scrolled to. A view keeps no primitives, so it keeps
 * this and hands the same one on every render. Scrolling is asked for and is not an attribute, because the
 * person moves a scroll view as often as its view does: an attribute would take it back to where it was.
 */
final class ScrollPosition
{
    /** @var WeakReference<TKScrollView>|null */
    private ?WeakReference $view = null;

    /** @var array{0: int, 1: int}|null the offset asked for while there was no scroll view to scroll */
    private ?array $wanted = null;

    /**
     * Scrolls the scroll view to an offset, in points from the upper-left corner of its content, or does so
     * once there is one. No handler hears of it.
     */
    public function scrollTo(int $x, int $y): void
    {
        $view = $this->view();
        $this->wanted = is_null($view) ? [$x, $y] : null;
        $view?->scrollTo($x, $y);
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function offset(): array
    {
        return $this->view()?->offset() ?? [0, 0];
    }

    /**
     * The scroll view this stands for from now on, which is scrolled when that was asked for before.
     */
    public function bind(TKScrollView $view): void
    {
        $this->view = WeakReference::create($view);

        if (!is_null($this->wanted)) {
            $this->scrollTo(...$this->wanted);
        }
    }

    private function view(): ?TKScrollView
    {
        $view = $this->view?->get();

        return $view?->isRemoved() ? null : $view;
    }
}
