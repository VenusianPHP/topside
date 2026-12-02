<?php

namespace Surface\Targets;

use Surface\Graphics\DrawList;

/**
 * What a target that is given a draw list does with it: it draws the list itself through a presenter over itself, when
 * it is shown the list, when told to redraw, and when its size in pixels or its scale differs from the one the list was
 * last drawn at. The target says when its native may have changed with redrawIfResized(), and lets go of the presenter
 * with releasePresenter() when it goes.
 *
 * The target answers its size in pixels and its scale, refuses a call once it is gone with guardLive(), and may hear
 * of a list shown or taken away with listShown().
 */
trait ShowsDrawList
{
    private ?Presenter $presenter = null;

    private ?string $engine = null;

    /** @var array{int, int, float}|null the pixel width, pixel height and scale the list was last drawn at */
    private ?array $drawn_pixels = null;

    public function shown(): ?DrawList
    {
        return $this->presenter?->list();
    }

    public function setShown(?DrawList $list): static
    {
        $this->guardLive();

        if (is_null($list) && is_null($this->presenter)) {
            return $this;
        }

        $this->presenter ??= new Presenter($this, $this->engine);
        $this->presenter->shows($list);
        $this->drawnNow();
        $this->listShown(! is_null($list));

        return $this;
    }

    public function engine(): ?string
    {
        return $this->engine;
    }

    public function setEngine(?string $engine): static
    {
        $this->guardLive();

        if ($engine === $this->engine) {
            return $this;
        }

        $this->engine = $engine;
        $list = $this->presenter?->list();
        $this->presenter?->release();
        $this->presenter = null;
        if (! is_null($list)) {
            $this->presenter = new Presenter($this, $engine);
            $this->presenter->shows($list);
            $this->drawnNow();
        }

        return $this;
    }

    public function redraw(): static
    {
        $this->guardLive();

        $this->presenter?->redraw();
        $this->drawnNow();

        return $this;
    }

    /** Draws the list again when the target's size in pixels or its scale differs from the one it was last drawn at. */
    protected function redrawIfResized(): void
    {
        if (is_null($this->presenter?->list())) {
            return;
        }

        [$width, $height] = $this->readPixelSize();
        $pixels = [$width, $height, $this->readScale()];
        if ($pixels !== $this->drawn_pixels && ! in_array(0, [$width, $height], true)) {
            $this->presenter->redraw();
            $this->drawn_pixels = $pixels;
        }
    }

    /** The presenter lets go of its frame and its list; nothing is drawn after this until a list is shown again. */
    protected function releasePresenter(): void
    {
        $this->presenter?->release();
        $this->presenter = null;
    }

    /** Told after setShown() whether the target now shows a list. */
    protected function listShown(bool $shows): void {}

    /** Remembers the pixel size and scale the list was just drawn at, when it was drawn at one. */
    private function drawnNow(): void
    {
        [$width, $height] = $this->readPixelSize();
        if (! is_null($this->presenter?->list()) && ! in_array(0, [$width, $height], true)) {
            $this->drawn_pixels = [$width, $height, $this->readScale()];
        }
    }

    /** @return array{int, int} width, height in pixels */
    abstract protected function readPixelSize(): array;

    /** How many pixels one of the target's own units covers. */
    abstract protected function readScale(): float;

    /** Refuses a call once the target is gone. */
    abstract protected function guardLive(): void;
}
