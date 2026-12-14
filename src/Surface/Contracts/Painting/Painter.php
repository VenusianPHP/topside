<?php

namespace Surface\Contracts\Painting;

use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\DrawingCommands;
use Surface\Contracts\Drawing\Commands\RecordedCommands;

/**
 * Translates drawing commands into a target owned by a painting library.
 */
interface Painter extends DrawingCommands
{
    public function status(): PaintingStatus;

    /**
     * Prepares the target for the given geometry and format, in memory the library allocates or in
     * the memory given; replaces the target when any of the three differs.
     */
    public function prepare(
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): bool;

    /**
     * Starts a frame. With no rectangle the whole target is cleared to transparent; with some, in
     * points, only they are cleared and drawing is clipped to them.
     */
    public function begin(Rect ...$changed): bool;

    /**
     * Finishes the current frame so the result is complete.
     */
    public function end(): bool;

    /**
     * Plays a finished recording between begin() and end(). The same buffer object as the last one
     * rendered, with nothing named as changed, paints nothing.
     */
    public function render(RecordedCommands $buffer, Rect ...$changed): bool;

    /**
     * Frees the target and everything kept for it.
     */
    public function release(): static;
}
