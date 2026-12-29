<?php

namespace Surface\Contracts\Painting;

/**
 * A package's own drawing, made where a painter runs and handed the painter there. It may be an
 * engine's scene, a chart, a video effect or a widget library's own shaders: the painter does not
 * know which.
 *
 * It is one object for each painting side and is handed the painter on every call, so one drawer
 * serves every painter of that side. What it makes with a painter it keeps by that painter.
 */
interface PaintingDrawer
{
    /**
     * Draws with the painter, inside a frame, where its command lies in the recording: the drawing
     * commands, and the mesh calls when the painter is a DrawsMeshes. The painter saved its state
     * before this call and restores it after.
     *
     * @param string $values the caller's block for this frame, packed as this drawer lays it out
     */
    public function draw(Painter $painter, string $values): void;

    /**
     * Takes a message from the caller, outside a frame, and answers it: upload this, let that go,
     * report what is held.
     */
    public function told(Painter $painter, string $message): string;

    /**
     * Lets go of every mesh, texture and target made with that painter, as the painter lets its
     * target go.
     */
    public function released(Painter $painter): void;
}
