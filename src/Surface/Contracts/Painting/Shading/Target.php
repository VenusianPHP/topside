<?php

namespace Surface\Contracts\Painting\Shading;

/**
 * A target a painter made to a caller's shape, drawn into with into() and read by later draws
 * through its textures. It is kept until the painter is released, through every time the painter is
 * prepared again.
 */
interface Target
{
    public function width(): int;

    public function height(): int;

    /**
     * The colour a fragment shader's output at that location is written to, as a texture a later
     * draw reads.
     *
     * @throws \OutOfRangeException when the target holds no colour at that index
     */
    public function color(int $index = 0): Texture;

    /**
     * The target's depth as a texture a later draw reads; null when its shape did not ask to read it.
     */
    public function depth(): ?Texture;
}
