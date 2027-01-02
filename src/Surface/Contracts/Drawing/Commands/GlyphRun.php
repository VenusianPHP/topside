<?php

namespace Surface\Contracts\Drawing\Commands;

/**
 * Glyphs a library set, held in that library's memory, or the text a library that maps text to its
 * glyphs as it draws keeps as its run. A painter of the library that set a run draws it, as it can use
 * the font the run was set with; so does a painter that draws with shaders, when the library's driver is
 * a SuppliesGlyphShapes. A run no library set is given as an outline, which every painter fills.
 */
interface GlyphRun
{
    /**
     * How many glyphs are in the run.
     */
    public function count(): int;

    /**
     * Address of the glyph ids, one uint32 each, glyphStride() bytes apart.
     */
    public function glyphs(): int;

    /**
     * Bytes from one glyph id to the next.
     */
    public function glyphStride(): int;

    /**
     * Address of the glyphs' placements, positionStride() bytes apart, each laid out as placement()
     * names.
     */
    public function positions(): int;

    /**
     * Bytes from one placement to the next.
     */
    public function positionStride(): int;

    /**
     * How the library that set the run lays out a placement, in that library's own numbering.
     */
    public function placement(): int;

    /**
     * Font size in points.
     */
    public function size(): float;

    /**
     * The font's file, face index and variation values.
     */
    public function font(): FontSource;

    /**
     * The library that set the run, by name: the name its font loading driver is added under, or for
     * a library that draws faces another library opened, its own name. Null for a run given as an
     * outline.
     */
    public function library(): ?string;

    /**
     * The run's UTF-8 text, for a library that maps text to its glyphs as it draws it: its ids and
     * placements are then 0. Null when the library set its glyphs into memory, and for a run given as
     * an outline.
     */
    public function text(): ?string;

    /**
     * The whole run as one path, relative to the run's origin; null for a run a library set.
     */
    public function outline(): ?Path;
}
