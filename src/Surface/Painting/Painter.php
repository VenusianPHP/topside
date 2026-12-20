<?php

namespace Surface\Painting;

use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Painting\PaintingStatus;
use Surface\Contracts\Painting\StateMachines\PainterReady;

/**
 * Base painter for a library whose result is pixels in memory: it prepares a target in memory the
 * library allocates or in memory it is given, and answers that memory. Everything a painter does
 * whatever its target is comes from CommandPainter.
 */
abstract class Painter extends CommandPainter implements PaintsMemory
{
    protected ?PixelMemory $given_memory = null;

    public function memory(): ?PixelMemory
    {
        return $this->state->memory;
    }

    /**
     * @return list<PixelFormat>
     */
    public function formats(): array
    {
        return [PixelFormat::ARGB8888];
    }

    public function prepare(
        SurfaceGeometry $geometry,
        PixelFormat $format = PixelFormat::ARGB8888,
        ?PixelMemory $into = null,
    ): bool {
        $refusal = $this->prepareRefusal($geometry, $format, $into);

        if (!is_null($refusal)) {
            $this->bridge->logFailure("Painter [{$this->name}] did not prepare: {$refusal}.");

            return false;
        }

        $effective = new SurfaceGeometry(
            $geometry->width,
            $geometry->height,
            $geometry->scale,
            $format,
            $geometry->rotation,
        );

        if (
            $this->status() === PaintingStatus::READY
            && $this->geometry() == $effective
            && $this->samePixelMemory($this->given_memory, $into)
        ) {
            return true;
        }

        $had_target = $this->status() !== PaintingStatus::UNPREPARED;
        $allocated = $this->allocateTarget($effective, $into);

        if (is_null($allocated)) {
            $this->bridge->logFailure(
                "Painter [{$this->name}] did not prepare: its library could not allocate a {$effective->width} x {$effective->height} target.",
            );

            return false;
        }

        if ($had_target) {
            $this->releasePreviousTarget();
        }

        $this->resetCaches();
        $this->given_memory = $into;
        $this->last_buffer = null;
        $this->repainted = [];
        $this->state = new PainterReady($effective, $allocated);

        return true;
    }

    public function release(): static
    {
        parent::release();
        $this->given_memory = null;

        return $this;
    }

    protected function releasePreviousTarget(): void
    {
        $this->freeTarget();
    }

    protected function prepareRefusal(
        SurfaceGeometry $geometry,
        PixelFormat $format,
        ?PixelMemory $into,
    ): ?string {
        $refusal = $this->targetRefusal($geometry);

        if (!is_null($refusal)) {
            return $refusal;
        }

        if (!in_array($format, $this->formats(), true)) {
            return "pixel format [{$format->name}] is not supported";
        }

        if (!is_null($into) && ($into->address === 0 || $into->pitch < 1)) {
            return 'the given pixel memory is not valid';
        }

        return null;
    }

    protected function samePixelMemory(?PixelMemory $left, ?PixelMemory $right): bool
    {
        if (is_null($left) && is_null($right)) {
            return true;
        }

        if (is_null($left) || is_null($right)) {
            return false;
        }

        return $left->address === $right->address && $left->pitch === $right->pitch;
    }

    abstract protected function allocateTarget(SurfaceGeometry $geometry, ?PixelMemory $into): ?PixelMemory;
}
