<?php

namespace Surface\Typography\Drivers\C;

use Closure;
use LetterCoverage;
use LetterException;
use LetterKept;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use ValueError;

/**
 * What the c drivers share: the check that the letters extension is loaded, its refusals as the component's own, and
 * the extension's memory as the classes that say where memory lies. Each is one native call or none; no glyph, point
 * or pixel is read here.
 */
final class CMemory
{
    /** @throws TypographyException When the letters extension is not loaded. */
    public static function extension(): void
    {
        if (! extension_loaded('letters')) {
            throw new TypographyException('The c typography drivers are the letters extension\'s, which is not loaded.');
        }
    }

    /**
     * What a call into the extension answers, its refusal as a TypographyException.
     *
     * @template T
     *
     * @param Closure(): T $call
     * @return T
     *
     * @throws TypographyException When the extension refuses what it was handed.
     */
    public static function ask(Closure $call): mixed
    {
        try {
            return $call();
        } catch (LetterException|ValueError $refusal) {
            throw new TypographyException($refusal->getMessage(), 0, $refusal);
        }
    }

    /**
     * What a call that reads a face's glyphs answers, its refusal as a TypographyException naming the face's source:
     * "Cannot read <key>: <the extension's refusal>".
     *
     * @template T
     *
     * @param Closure(): T $call
     * @return T
     *
     * @throws TypographyException When the extension refuses what it was handed.
     */
    public static function read(FontSource $source, Closure $call): mixed
    {
        try {
            return $call();
        } catch (LetterException|ValueError $refusal) {
            throw new TypographyException("Cannot read {$source->key()}: {$refusal->getMessage()}", 0, $refusal);
        }
    }

    /**
     * A lent outline copied into memory the extension owns, in one native call.
     *
     * @throws TypographyException When the outline cannot be what its layout says.
     */
    public static function kept(OutlineMemory $outline): LetterKept
    {
        return self::ask(static fn (): LetterKept => new LetterKept(
            $outline->points, $outline->contours,
            $outline->xy, $outline->pointStep, $outline->coordinateBytes,
            $outline->tags, $outline->tagBits, $outline->onCurve, $outline->quadratic, $outline->cubic,
            $outline->ends, $outline->endBytes,
            $outline->unit, $outline->rule === FillRule::EVEN_ODD,
        ));
    }

    /** Where a kept outline lies, in the layout the extension keeps one in. It is not lent: the outline owns it. */
    public static function outline(LetterKept $kept): OutlineMemory
    {
        return new OutlineMemory(
            $kept->points(), $kept->contours(),
            $kept->pointsAddress(), 16, 8,
            $kept->tagsAddress(), LETTER_TAG_MASK, LETTER_TAG_ON, LETTER_TAG_QUADRATIC, LETTER_TAG_CUBIC,
            $kept->endsAddress(), 4,
            $kept->unit(), $kept->evenOdd() ? FillRule::EVEN_ODD : FillRule::NON_ZERO,
            $kept,
        );
    }

    /** Where the extension's coverage lies. The coverage owns it. */
    public static function mask(LetterCoverage $coverage): GlyphMask
    {
        return new GlyphMask(
            $coverage->address(), $coverage->width(), $coverage->height(), $coverage->stride(),
            $coverage->left(), $coverage->top(), MaskDepth::from($coverage->depth()), $coverage->full(), $coverage,
        );
    }
}
