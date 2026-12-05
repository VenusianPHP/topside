<?php

namespace Surface\Contracts\Graphics;

/** A leaf: recorded drawing calls. It never changes once recorded. */
interface Picture extends Node
{
    /** Every recorded call in order; a glyph run only when $reader is a GlyphReader as well. */
    public function replay(PictureReader $reader): void;

    /** Whether a glyph run was recorded. */
    public function holdsGlyphs(): bool;

    /** @return array{float, float, float, float}|null x, y, width, height; null when it draws nothing */
    public function bounds(): ?array;
}