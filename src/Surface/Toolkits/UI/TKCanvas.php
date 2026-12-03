<?php

namespace Surface\Toolkits\UI;

use Surface\Engines\PixelMemory;
use Surface\Targets\ShowsDrawList;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Engines\FrameResponse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Engines\OffscreenSurface;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Toolkits\CanvasException;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Toolkits\ToolkitException;
use Surface\Contracts\Toolkits\UI\TKCanvas as PrimitiveContract;

/**
 * A rectangle the application draws itself. It is a target that lends nothing: surface() hands an engine the canvas's
 * size in pixels, its scale and the one format the toolkit shows, and the engine draws into a frame of its own.
 * present() shows that frame's memory. Nothing here reads a pixel.
 *
 * Given a draw list to show, it draws it itself through a presenter over itself: when it is shown the list, when told to
 * redraw, and when its size in pixels or its scale changes. It hears its native's resizes for that whenever it has a
 * list, whether or not the application watches; ViewResized and CanvasResized are still posted only while it does.
 * Removing the canvas releases the presenter.
 *
 * The toolkit's side is four hooks: its pixel size, its scale, the format it shows, and showing a memory. The first
 * three are asked each time, so a resize or a change of screen is seen at once.
 */
abstract class TKCanvas extends TKPrimitive implements PrimitiveContract
{
    use ShowsDrawList;

    /** The memory the toolkit was last handed, kept so it stays alive while the toolkit shows it. */
    private ?PixelMemory $shown = null;

    /** @var array{int, int, float}|null the pixel width, pixel height and scale the last CanvasResized carried, while watching */
    private ?array $posted_pixels = null;

    /** Whether the native is heard for the list's sake: the canvas shows one. */
    private bool $following = false;

    public function surface(): DrawingSurface
    {
        [$width, $height] = $this->readPixelSize();

        return new OffscreenSurface($width, $height, $this->readScale(), [$this->readFormat()]);
    }

    public function watchSize(bool $on = true): static
    {
        $changes = $on !== $this->isWatchingSize();
        parent::watchSize($on);
        if ($changes) {
            $this->posted_pixels = null;
        }
        if ($changes && ! $on && $this->following) {
            // The application stopped watching; the list still needs the native's resizes.
            $this->applyWatchSize(true);
        }

        return $this;
    }

    /**
     * The canvas and what it shows go: the presenter lets go of its frame.
     */
    public function remove(): void
    {
        parent::remove();

        $this->releasePresenter();
    }

    /**
     * Shows the frame of $response. A frame that gives a SwapTarget is presented on it from its Texture, on the card: no
     * memory is asked for, and a place with no image to give shows nothing of that frame. Any other frame is shown from
     * its memory: the rects of $response->changed. The memory kept is the response's frame's, which need not be the
     * frame that was asked for. A response with no rects changed and the very memory the canvas already shows asks
     * nothing of the toolkit.
     *
     * @throws CanvasException When the frame is not in the format the toolkit shows, or not the canvas's pixel size now.
     * @throws ToolkitException When the toolkit cannot take the memory as it lies.
     */
    public function present(FrameResponse $response): void
    {
        $this->guardLive();

        if (in_array(SwapTarget::class, $response->frame->gives(), true)) {
            $response->frame->give(SwapTarget::class)->present($response->frame->give(Texture::class));

            return;
        }

        $memory = $response->frame->give(PixelMemory::class);
        $format = $this->readFormat();
        if (! $memory->format->equals($format)) {
            throw CanvasException::formatDiffers($format, $memory->format);
        }

        [$width, $height] = $this->readPixelSize();
        if ($memory->width !== $width || $memory->height !== $height) {
            throw CanvasException::sizeDiffers($width, $height, $memory);
        }

        if ($response->changed === [] && $memory === $this->shown) {
            return;
        }

        $this->applyMemory($memory, $response->changed);
        // Kept once the toolkit took it, and until the next one is.
        $this->shown = $memory;
    }

    /**
     * The native may have changed size or scale: ViewResized as for any view, which says its size in the toolkit's units
     * changed, then CanvasResized when the pixel size or the scale differs from the last one posted. Under the same rules:
     * while watching, not removed, and never with a 0 side. The toolkit calls this for a change of scale as for a change
     * of size.
     */
    protected function sizeChanged(): void
    {
        if (! $this->isRemoved()) {
            $this->redrawIfResized();
        }

        parent::sizeChanged();

        if (! $this->isWatchingSize() || $this->isRemoved()) {
            return;
        }

        [$width, $height] = $this->readPixelSize();
        $pixels = [$width, $height, $this->readScale()];
        if ($pixels === $this->posted_pixels || in_array(0, [$width, $height], true)) {
            return;
        }

        $this->posted_pixels = $pixels;
        $this->window()->postLatest('canvas.resized.'.$this->uuid(), new CanvasResized($this->window()->name(), $this->path(), $this->uuid(), $width, $height, $pixels[2]));
    }

    /** Hears the native's resizes for the list's sake while it shows one, and lets go of them when it no longer does and nobody watches. */
    protected function listShown(bool $on): void
    {
        if ($on === $this->following) {
            return;
        }

        $this->following = $on;
        if (! $this->isWatchingSize()) {
            $this->applyWatchSize($on);
        }
    }

    /** @return array{int, int} width, height in pixels */
    abstract protected function readPixelSize(): array;

    /** How many pixels one of the toolkit's units covers. */
    abstract protected function readScale(): float;

    /** The one format the toolkit shows. */
    abstract protected function readFormat(): FormatSpec;

    /**
     * Shows $memory. The memory stays alive until the next call, and the toolkit may read it until then.
     *
     * @param list<array{int, int, int, int}> $rects x, y, width, height in pixels: what changed in it
     *
     * @throws ToolkitException When the toolkit cannot take the memory as it lies.
     */
    abstract protected function applyMemory(PixelMemory $memory, array $rects): void;
}
