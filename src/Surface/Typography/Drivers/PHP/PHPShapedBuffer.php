<?php

namespace Surface\Typography\Drivers\PHP;

use FFI;
use FFI\CData;
use Surface\NutsAndBolts\ShapedMemory;

/**
 * Growable FFI-backed shaped glyph buffer mirroring ext-letters' lt_sbuf: glyphs, clusters, advances and offsets live
 * directly in contiguous 32-bit C arrays throughout shaping so ShapedMemory exposes them with zero copy.
 */
final class PHPShapedBuffer
{
    public CData $glyphs;

    public CData $clusters;

    public CData $xAdvances;

    public CData $yAdvances;

    public CData $xOffsets;

    public CData $yOffsets;

    /** @var list<int> */
    public array $ligId = [];

    /** @var list<int> */
    public array $ligComp = [];

    /** @var list<int> 0=none, 1=mark, 2=cursive */
    public array $attachType = [];

    /** @var list<int> relative offset to attached glyph */
    public array $attachChain = [];

    public int $count = 0;

    public int $nextLigId = 1;

    private int $cap;

    public function __construct(int $initialCap = 32)
    {
        $this->cap = max(1, $initialCap);
        $this->glyphs = PHPMemory::owned('uint32_t', $this->cap);
        $this->clusters = PHPMemory::owned('uint32_t', $this->cap);
        $this->xAdvances = PHPMemory::owned('int32_t', $this->cap);
        $this->yAdvances = PHPMemory::owned('int32_t', $this->cap);
        $this->xOffsets = PHPMemory::owned('int32_t', $this->cap);
        $this->yOffsets = PHPMemory::owned('int32_t', $this->cap);
    }

    public function reserve(int $need): void
    {
        if ($need <= $this->cap) {
            return;
        }
        $newCap = $this->cap;
        while ($newCap < $need) {
            $newCap *= 2;
        }
        $nG = PHPMemory::owned('uint32_t', $newCap);
        $nC = PHPMemory::owned('uint32_t', $newCap);
        $nXa = PHPMemory::owned('int32_t', $newCap);
        $nYa = PHPMemory::owned('int32_t', $newCap);
        $nXo = PHPMemory::owned('int32_t', $newCap);
        $nYo = PHPMemory::owned('int32_t', $newCap);
        if ($this->count > 0) {
            $bytes = $this->count * 4;
            FFI::memcpy($nG, $this->glyphs, $bytes);
            FFI::memcpy($nC, $this->clusters, $bytes);
            FFI::memcpy($nXa, $this->xAdvances, $bytes);
            FFI::memcpy($nYa, $this->yAdvances, $bytes);
            FFI::memcpy($nXo, $this->xOffsets, $bytes);
            FFI::memcpy($nYo, $this->yOffsets, $bytes);
        }
        $this->glyphs = $nG;
        $this->clusters = $nC;
        $this->xAdvances = $nXa;
        $this->yAdvances = $nYa;
        $this->xOffsets = $nXo;
        $this->yOffsets = $nYo;
        $this->cap = $newCap;
    }

    public function push(int $glyph, int $cluster): void
    {
        $i = $this->count;
        $this->reserve($i + 1);
        $this->glyphs[$i] = $glyph;
        $this->clusters[$i] = $cluster;
        $this->xAdvances[$i] = 0;
        $this->yAdvances[$i] = 0;
        $this->xOffsets[$i] = 0;
        $this->yOffsets[$i] = 0;
        $this->ligId[$i] = 0;
        $this->ligComp[$i] = 0;
        $this->attachType[$i] = 0;
        $this->attachChain[$i] = 0;
        $this->count = $i + 1;
    }

    /**
     * Replaces element at $pos with $newGlyphs (preserving cluster and ligature metadata).
     *
     * @param list<int> $newGlyphs
     */
    public function replace(int $pos, array $newGlyphs): void
    {
        $n = count($newGlyphs);
        if ($n === 0) {
            $this->delete($pos);

            return;
        }
        $cluster = (int) $this->clusters[$pos];
        $ligId = $this->ligId[$pos];
        $ligComp = $this->ligComp[$pos];
        if ($n === 1) {
            $this->glyphs[$pos] = $newGlyphs[0];

            return;
        }
        $extra = $n - 1;
        $this->reserve($this->count + $extra);
        for ($i = $this->count - 1; $i > $pos; $i--) {
            $dst = $i + $extra;
            $this->glyphs[$dst] = $this->glyphs[$i];
            $this->clusters[$dst] = $this->clusters[$i];
            $this->xAdvances[$dst] = $this->xAdvances[$i];
            $this->yAdvances[$dst] = $this->yAdvances[$i];
            $this->xOffsets[$dst] = $this->xOffsets[$i];
            $this->yOffsets[$dst] = $this->yOffsets[$i];
            $this->ligId[$dst] = $this->ligId[$i];
            $this->ligComp[$dst] = $this->ligComp[$i];
            $this->attachType[$dst] = $this->attachType[$i];
            $this->attachChain[$dst] = $this->attachChain[$i];
        }
        for ($k = 0; $k < $n; $k++) {
            $dst = $pos + $k;
            $this->glyphs[$dst] = $newGlyphs[$k];
            $this->clusters[$dst] = $cluster;
            $this->xAdvances[$dst] = 0;
            $this->yAdvances[$dst] = 0;
            $this->xOffsets[$dst] = 0;
            $this->yOffsets[$dst] = 0;
            $this->ligId[$dst] = $ligId;
            $this->ligComp[$dst] = $ligComp;
            $this->attachType[$dst] = 0;
            $this->attachChain[$dst] = 0;
        }
        $this->count += $extra;
    }

    public function delete(int $pos): void
    {
        for ($i = $pos; $i + 1 < $this->count; $i++) {
            $this->glyphs[$i] = $this->glyphs[$i + 1];
            $this->clusters[$i] = $this->clusters[$i + 1];
            $this->xAdvances[$i] = $this->xAdvances[$i + 1];
            $this->yAdvances[$i] = $this->yAdvances[$i + 1];
            $this->xOffsets[$i] = $this->xOffsets[$i + 1];
            $this->yOffsets[$i] = $this->yOffsets[$i + 1];
            $this->ligId[$i] = $this->ligId[$i + 1];
            $this->ligComp[$i] = $this->ligComp[$i + 1];
            $this->attachType[$i] = $this->attachType[$i + 1];
            $this->attachChain[$i] = $this->attachChain[$i + 1];
        }
        $this->count--;
        unset(
            $this->ligId[$this->count],
            $this->ligComp[$this->count],
            $this->attachType[$this->count],
            $this->attachChain[$this->count],
        );
    }

    public function reverse(): void
    {
        $n = $this->count;
        for ($lo = 0, $hi = $n - 1; $lo < $hi; $lo++, $hi--) {
            $tg = (int) $this->glyphs[$lo];
            $this->glyphs[$lo] = $this->glyphs[$hi];
            $this->glyphs[$hi] = $tg;

            $tc = (int) $this->clusters[$lo];
            $this->clusters[$lo] = $this->clusters[$hi];
            $this->clusters[$hi] = $tc;

            $txa = (int) $this->xAdvances[$lo];
            $this->xAdvances[$lo] = $this->xAdvances[$hi];
            $this->xAdvances[$hi] = $txa;

            $tya = (int) $this->yAdvances[$lo];
            $this->yAdvances[$lo] = $this->yAdvances[$hi];
            $this->yAdvances[$hi] = $tya;

            $txo = (int) $this->xOffsets[$lo];
            $this->xOffsets[$lo] = $this->xOffsets[$hi];
            $this->xOffsets[$hi] = $txo;

            $tyo = (int) $this->yOffsets[$lo];
            $this->yOffsets[$lo] = $this->yOffsets[$hi];
            $this->yOffsets[$hi] = $tyo;

            [$this->ligId[$lo], $this->ligId[$hi]] = [$this->ligId[$hi], $this->ligId[$lo]];
            [$this->ligComp[$lo], $this->ligComp[$hi]] = [$this->ligComp[$hi], $this->ligComp[$lo]];
            [$this->attachType[$lo], $this->attachType[$hi]] = [$this->attachType[$hi], $this->attachType[$lo]];
            [$this->attachChain[$lo], $this->attachChain[$hi]] = [$this->attachChain[$hi], $this->attachChain[$lo]];
        }
    }

    public function memory(int $unit): ShapedMemory
    {
        return new ShapedMemory(
            count: $this->count,
            glyphs: PHPMemory::first($this->glyphs, 'uint32_t'),
            glyphStep: 4,
            clusters: PHPMemory::first($this->clusters, 'uint32_t'),
            clusterStep: 4,
            xAdvances: PHPMemory::first($this->xAdvances, 'int32_t'),
            xAdvanceStep: 4,
            yAdvances: PHPMemory::first($this->yAdvances, 'int32_t'),
            yAdvanceStep: 4,
            xOffsets: PHPMemory::first($this->xOffsets, 'int32_t'),
            xOffsetStep: 4,
            yOffsets: PHPMemory::first($this->yOffsets, 'int32_t'),
            yOffsetStep: 4,
            unit: $unit,
            owner: $this,
        );
    }
}
