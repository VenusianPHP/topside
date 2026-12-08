<?php

namespace Surface\Typography\Typesetters;

use LetterBreaks;
use LetterCoverage;
use LetterGlyphs;
use LetterKeep;
use LetterMasks;
use LetterPath;
use LetterShaped;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\Rasterizer;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\Typesetter;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\GlyphMemory;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\NutsAndBolts\PathMemory;
use Surface\NutsAndBolts\TypesetRun;
use Surface\Typography\Drivers\C\CMemory;
use Surface\Typography\Faces\CFontFace;
use Surface\Typography\Rasterizers\CRasterizer;
use WeakMap;

/**
 * The typesetter over the letters extension: glyph memory is read and written in the extension's C, one native call
 * for each of its own, and what it keeps of a face lies in the extension's memory. With the c rasterizer a run's
 * coverage is one native call too; with any other it is put together over that rasterizer's calls.
 */
final class CTypesetter implements Typesetter
{
    /** @var WeakMap<FontFace, LetterKeep> */
    private WeakMap $keeps;

    private readonly LetterMasks $masks;

    /** The coverage put together over a rasterizer that is not the extension's; null with the c rasterizer. */
    private readonly ?RunMasks $joined;

    /**
     * @param int $masks the most bytes of coverage it keeps
     *
     * @throws TypographyException When the letters extension is not loaded.
     */
    public function __construct(Rasterizer $rasterizer, int $masks)
    {
        CMemory::extension();
        $this->keeps = new WeakMap();
        $this->masks = CMemory::ask(static fn (): LetterMasks => new LetterMasks($masks));
        $this->joined = $rasterizer instanceof CRasterizer ? null : new RunMasks($rasterizer, $masks);
    }

    public function missing(ShapedRun $run): array
    {
        return self::shaped($run)->missing();
    }

    public function cluster(ShapedRun $run, int $at): array
    {
        if ($at < $run->from() || $at >= $run->to()) {
            throw new TypographyException("Byte {$at} does not lie in the run's {$run->from()} up to {$run->to()}.");
        }
        $shaped = self::shaped($run);

        return CMemory::ask(static fn (): array => $shaped->cluster($at));
    }

    public function advance(ShapedRun $run, int $from, int $to): float
    {
        self::within($run, $from, $to);
        $shaped = self::shaped($run);

        return CMemory::ask(static fn (): float => $shaped->advance($from, $to));
    }

    public function breakMemory(int $length): BreakMemory
    {
        $breaks = CMemory::ask(static fn (): LetterBreaks => new LetterBreaks($length));

        return new BreakMemory($breaks->address(), $breaks->length(), $breaks);
    }

    public function fit(string $text, array $runs, BreakMemory $breaks, BreakValues $values, float $width): array
    {
        if (preg_match('//u', $text) !== 1) {
            throw new TypographyException('A paragraph to fit is UTF-8.');
        }
        if ($breaks->length < strlen($text)) {
            throw new TypographyException("Break memory holds {$breaks->length} bytes, need ".strlen($text).'.');
        }
        $shaped = array_map(self::shaped(...), $runs);

        return CMemory::ask(static fn (): array => LetterShaped::fit($text, $shaped, $breaks->address, $values->may, $values->must, $width));
    }

    public function reach(ShapedRun $run, int $from, int $at, BreakMemory $stops, int $stop): float
    {
        self::within($run, $from, $at);
        self::stopsOf($run, $stops, $stop);
        $shaped = self::shaped($run);

        return CMemory::ask(static fn (): float => $shaped->reach($from, $at, $stops->address, $stops->length, $stop));
    }

    public function stop(ShapedRun $run, int $from, int $to, float $distance, BreakMemory $stops, int $stop): array
    {
        self::within($run, $from, $to);
        self::stopsOf($run, $stops, $stop);
        if (is_nan($distance)) {
            throw new TypographyException('A distance along a run is a number.');
        }
        $shaped = self::shaped($run);

        return CMemory::ask(static fn (): array => $shaped->stop($from, $to, $distance, $stops->address, $stops->length, $stop));
    }

    public function around(BreakMemory $stops, int $stop, int $at): array
    {
        self::stopValue($stops, $stop);
        if ($at < 0 || $at > $stops->length) {
            throw new TypographyException("Byte {$at} is not within 0 and {$stops->length}.");
        }

        return CMemory::ask(static fn (): array => LetterBreaks::around($stops->address, $stops->length, $stop, $at));
    }

    public function place(ShapedRun $run, int $from, int $to, FontFace $face, float $size, float $x, float $y): GlyphRun
    {
        self::within($run, $from, $to);
        $shaped = self::shaped($run);
        $glyphs = CMemory::ask(static fn (): LetterGlyphs => $shaped->place($from, $to, $x, $y));

        return new TypesetRun($face, $size, new GlyphMemory($glyphs->glyphsAddress(), $glyphs->positionsAddress(), $glyphs->count(), $glyphs), $this);
    }

    public function lacking(GlyphRun $run, ?float $maskSize): array
    {
        $glyphs = self::glyphs($run);
        $keep = $this->keep($run->face());

        return CMemory::ask(static fn (): array => $glyphs->lacking($keep, $maskSize));
    }

    public function keepOutline(FontFace $face, int $glyph, OutlineMemory $outline): void
    {
        $keep = $this->keep($face);
        if (! $keep->outlines()) {
            throw new TypographyException("The face {$face->source()->key()} has no outlines to keep.");
        }
        $keep->keepOutline($glyph, CMemory::kept($outline));
    }

    public function keepMask(FontFace $face, int $glyph, float $size, GlyphMask $mask): void
    {
        $keep = $this->keep($face);
        if ($keep->outlines()) {
            throw new TypographyException("The face {$face->source()->key()} has outlines; its masks are made from them.");
        }
        if ($mask->depth !== MaskDepth::ONE_BYTE) {
            throw new TypographyException('A face\'s pixels are kept one byte a pixel.');
        }
        CMemory::ask(static fn () => $keep->keepPixels($glyph, $size, LetterCoverage::copy(
            $mask->address, $mask->width, $mask->height, $mask->stride, $mask->left, $mask->top, $mask->full,
        )));
    }

    public function outline(GlyphRun $run, FillRule $rule): ?PathMemory
    {
        $glyphs = self::glyphs($run);
        $keep = $this->keep($run->face());
        $size = $run->size();
        $path = CMemory::read($run->face()->source(), static fn (): ?LetterPath => $glyphs->outline($keep, $size, $rule === FillRule::EVEN_ODD));

        return is_null($path) ? null : new PathMemory($path->kindsAddress(), $path->segments(), $path->numbersAddress(), $path->count(), $path);
    }

    public function mask(GlyphRun $run, float $scale, MaskDepth $depth): GlyphMask
    {
        $glyphs = self::glyphs($run);
        $keep = $this->keep($run->face());
        $size = $run->size();
        if (is_null($this->joined)) {
            $masks = $this->masks;

            return CMemory::mask(CMemory::read($run->face()->source(), static fn (): LetterCoverage => $glyphs->mask($keep, $masks, $size, $scale, $depth->value)));
        }

        return $this->joined->mask(
            $run,
            static fn (int $at): array => [$glyphs->glyph($at), $glyphs->x($at), $glyphs->y($at)],
            $keep,
            $keep->outlines(),
            static fn (int $glyph): ?OutlineMemory => is_null($kept = $keep->outline($glyph)) ? null : CMemory::outline($kept),
            static fn (int $glyph): ?GlyphMask => is_null($pixels = $keep->pixels($glyph, $size)) ? null : CMemory::mask($pixels),
            $scale,
            $depth,
        );
    }

    public function ink(GlyphRun $run): ?array
    {
        $glyphs = self::glyphs($run);
        $keep = $this->keep($run->face());
        $size = $run->size();

        return CMemory::read($run->face()->source(), static fn (): ?array => $glyphs->ink($keep, $size));
    }

    /** What is kept of a face, made the first time it is asked for and gone with the face. */
    private function keep(FontFace $face): LetterKeep
    {
        return $this->keeps[$face] ??= new LetterKeep($face instanceof CFontFace ? $face->native() : $face->outlines());
    }

    /**
     * The shaped run as the extension reads it, where its owner keeps it; nothing is copied.
     *
     * @throws TypographyException When the memory cannot be what it says.
     */
    private static function shaped(ShapedRun $run): LetterShaped
    {
        $m = $run->memory();

        return CMemory::ask(static fn (): LetterShaped => new LetterShaped(
            $m->count,
            $m->glyphs, $m->glyphStep,
            $m->clusters, $m->clusterStep,
            $m->xAdvances, $m->xAdvanceStep,
            $m->yAdvances, $m->yAdvanceStep,
            $m->xOffsets, $m->xOffsetStep,
            $m->yOffsets, $m->yOffsetStep,
            $m->unit, $run->from(), $run->to(), $m->owner,
        ));
    }

    /**
     * The extension's run behind one this typesetter placed.
     *
     * @throws TypographyException When another typesetter placed the run.
     */
    private static function glyphs(GlyphRun $run): LetterGlyphs
    {
        $owner = $run->memory()->owner;

        return $owner instanceof LetterGlyphs ? $owner : throw new TypographyException('The c typesetter reads the runs it placed, and this run is another typesetter\'s.');
    }

    /** @throws TypographyException When the caret stops are not the run's, or the value is not a byte's. */
    private static function stopsOf(ShapedRun $run, BreakMemory $stops, int $stop): void
    {
        if ($stops->length < $run->to()) {
            throw new TypographyException("Caret stops hold {$stops->length} bytes, need {$run->to()}.");
        }
        self::stopValue($stops, $stop);
    }

    /** @throws TypographyException When the memory has bytes and no address, or the value is not a byte's. */
    private static function stopValue(BreakMemory $stops, int $stop): void
    {
        if ($stops->length > 0 && $stops->address === 0) {
            throw new TypographyException('Caret stops at address 0 hold no bytes.');
        }
        if ($stop < 0 || $stop > 255) {
            throw new TypographyException("A caret stop's byte value is 0 to 255, got {$stop}.");
        }
    }

    /** @throws TypographyException When the range does not lie in the run's. */
    private static function within(ShapedRun $run, int $from, int $to): void
    {
        if ($from < $run->from() || $to > $run->to() || $from > $to) {
            throw new TypographyException("Bytes {$from} up to {$to} do not lie in the run's {$run->from()} up to {$run->to()}.");
        }
    }
}
