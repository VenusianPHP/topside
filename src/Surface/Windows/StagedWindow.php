<?php

namespace Surface\Windows;

use Surface\Engines\PixelMemory;
use Surface\Engines\FrameResponse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Targets\ShowsDrawList;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Windows\WindowException;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Windows\Mail\WindowClosed;
use Surface\Contracts\Windows\StagedWindow as WindowContract;

/**
 * A whole window from a windowing library, and a target: surface() hands an engine the window's size in pixels, its
 * scale, the formats it shows and the forms its place is lent in. An engine that takes a lent form draws on the place;
 * one that draws into a frame of its own has present() show that frame's memory. Nothing here reads a pixel.
 *
 * Given a draw list to show, it draws it itself through a presenter over itself: when it is shown the list, when told to
 * redraw, and when its size in pixels or its scale changes.
 *
 * The stager's side is four hooks: its pixel size, its scale, the formats it shows, and showing a memory. The first
 * three are asked each time, so a resize or a change of screen is seen at once. A stager's window calls sizeChanged()
 * when its library says the window may have changed size or scale, and closed() when its library says it is gone; its
 * close() closes it in the library and then calls closed().
 *
 * A window with a place to lend answers two more: the forms it lends it in, and the place in one of them. A window
 * that answers neither lends nothing.
 */
abstract class StagedWindow implements WindowContract
{
    use ShowsDrawList;

    /** The memory the library was last handed, kept so it stays alive while the library shows it. */
    private ?PixelMemory $shown_memory = null;

    private bool $closed = false;

    public function surface(): DrawingSurface
    {
        [$width, $height] = $this->readPixelSize();

        return new WindowSurface($width, $height, $this->readScale(), $this->readFormats(), $this->readLends(), $this->lend(...));
    }

    /**
     * Shows the frame of $response. A frame that gives a SwapTarget is presented on it from its Texture, on the card: no
     * memory is asked for, and a place with no image to give shows nothing of that frame. Any other frame is shown from
     * its memory: the rects of $response->changed. The memory kept is the response's frame's, which need not be the
     * frame that was asked for. A response with no rects changed and the very memory the window already shows asks
     * nothing of the library.
     *
     * @throws WindowException When the window is closed, or the frame is in no format the window shows, or is not the window's pixel size now.
     */
    public function present(FrameResponse $response): void
    {
        $this->guardLive();

        if (in_array(SwapTarget::class, $response->frame->gives(), true)) {
            $response->frame->give(SwapTarget::class)->present($response->frame->give(Texture::class));

            return;
        }

        $memory = $response->frame->give(PixelMemory::class);
        $formats = $this->readFormats();
        if (! array_any($formats, static fn (FormatSpec $format): bool => $memory->format->equals($format))) {
            throw WindowException::formatNotShown($memory->format, $formats);
        }

        [$width, $height] = $this->readPixelSize();
        if ($memory->width !== $width || $memory->height !== $height) {
            throw WindowException::sizeDiffers($width, $height, $memory);
        }

        if ($response->changed === [] && $memory === $this->shown_memory) {
            return;
        }

        $this->applyMemory($memory, $response->changed);
        // Kept once the library took it, and until the next one is.
        $this->shown_memory = $memory;
    }

    public function isOpen(): bool
    {
        return ! $this->closed;
    }

    /** The window may have changed size or scale: the list it shows is drawn again when its pixels did. */
    protected function sizeChanged(): void
    {
        if (! $this->closed) {
            $this->redrawIfResized();
        }
    }

    /**
     * The window is gone: the presenter lets go of its frame, the memory it showed is let go, and one WindowClosed is
     * posted on the event loop when there is one. Nothing more happens the second time.
     */
    protected function closed(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        $this->releasePresenter();
        $this->shown_memory = null;

        if (app()->isResolved('event-loop')) {
            app('event-loop')->post(new WindowClosed($this->title()));
        }
    }

    /** @throws WindowException Once the window is closed. */
    protected function guardLive(): void
    {
        if ($this->closed) {
            throw WindowException::closed($this->title());
        }
    }

    /** @return list<class-string> the forms the window's place is lent in, most wanted first; none when it lends nothing */
    protected function readLends(): array
    {
        return [];
    }

    /**
     * The window's place in $form, one of readLends(). It is asked at every lend, and answers the same object for the
     * same place while the window lives.
     *
     * @param class-string $form
     * @throws EngineException When the window does not lend its place in that form.
     */
    protected function lendPlace(string $form): object
    {
        throw EngineException::notLent($form, $this->readLends());
    }

    /**
     * @param class-string $form
     * @throws WindowException Once the window is closed.
     * @throws EngineException When the window does not lend its place in that form.
     */
    private function lend(string $form): object
    {
        $this->guardLive();

        return $this->lendPlace($form);
    }

    /** @return array{int, int} width, height in pixels */
    abstract protected function readPixelSize(): array;

    /** How many pixels one of the stager's units covers. */
    abstract protected function readScale(): float;

    /** @return list<FormatSpec> the formats the window shows, the one it takes best first */
    abstract protected function readFormats(): array;

    /**
     * Shows $memory. The memory stays alive until the next call, and the library may read it until then.
     *
     * @param list<array{int, int, int, int}> $rects x, y, width, height in pixels: what changed in it
     */
    abstract protected function applyMemory(PixelMemory $memory, array $rects): void;
}
