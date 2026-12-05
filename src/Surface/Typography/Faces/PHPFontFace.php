<?php

namespace Surface\Typography\Faces;

use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FaceMetrics;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\Typography\Drivers\PHP\PHPCff;
use Surface\Typography\Drivers\PHP\PHPFontBytes;
use Surface\Typography\Drivers\PHP\PHPGlyf;
use Surface\Typography\Drivers\PHP\PHPMemory;
use Surface\Typography\Drivers\PHP\PHPNumber;
use Surface\Typography\Drivers\PHP\PHPOutlineBuilder;
use Surface\Typography\Drivers\PHP\PHPOwned;
use Surface\Typography\Drivers\PHP\PHPSbit;
use Surface\Typography\Drivers\PHP\PHPSfnt;
use Surface\Typography\Drivers\PHP\PHPVariation;

/**
 * A face opened in pure PHP: reads head, maxp, hhea, OS/2, fvar, avar, MVAR, gvar, glyf+loca, CFF and CFF2 using the
 * same integer steps as ext-letters' LetterFace, writing outlines directly into FFI memory as 26.6 coordinates. A face
 * with no outlines is read from its strikes in EBLC with EBDT by the same steps, its pixels handed over in FFI memory.
 */
final class PHPFontFace implements FontFace
{
    /**
     * @param array<string, mixed>|null $gvar
     * @param list<int>|null $normalized
     */
    private function __construct(
        private readonly FontSource $source,
        private readonly int $unitsPerEm,
        private readonly int $glyphCount,
        private readonly int $ascender,
        private readonly int $descender,
        private readonly int $lineGap,
        private readonly ?PHPGlyf $glyf,
        private readonly ?PHPCff $cff,
        private readonly ?PHPSbit $sbit,
        private readonly ?array $gvar,
        private readonly ?array $normalized,
    ) {}

    public static function open(FontSource $source): self
    {
        try {
            $file = PHPFontBytes::readFile($source->path);
            $sfnt = PHPSfnt::open($file, $source->index);

            $head = $sfnt->table('head');
            if (is_null($head)) {
                throw new TypographyException("The face has no 'head' table.");
            }
            $unitsPerEm = $head->u16(18);
            $indexToLocFormat = $head->i16(50);
            if (is_null($unitsPerEm) || is_null($indexToLocFormat)) {
                throw new TypographyException("The 'head' table is {$head->length} bytes, short of the 54 it holds.");
            }
            if ($unitsPerEm < 16 || $unitsPerEm > 16384) {
                throw new TypographyException("The 'head' table's units per em, {$unitsPerEm}, lies outside 16 to 16384.");
            }

            $maxp = $sfnt->table('maxp');
            if (is_null($maxp)) {
                throw new TypographyException("The face has no 'maxp' table.");
            }
            $glyphCount = $maxp->u16(4);
            if (is_null($glyphCount)) {
                throw new TypographyException("The 'maxp' table is {$maxp->length} bytes, short of the 6 its glyph count needs.");
            }

            $hhea = $sfnt->table('hhea');
            if (is_null($hhea)) {
                throw new TypographyException("The face has no 'hhea' table.");
            }
            $hheaAsc = $hhea->i16(4);
            $hheaDesc = $hhea->i16(6);
            $hheaGap = $hhea->i16(8);
            $hheaLong = $hhea->u16(34);
            if (is_null($hheaAsc) || is_null($hheaDesc) || is_null($hheaGap) || is_null($hheaLong)) {
                throw new TypographyException("The 'hhea' table is {$hhea->length} bytes, short of the 36 it holds.");
            }

            $axes = PHPVariation::readFvar($sfnt);
            $axisCount = count($axes);
            $avar = PHPVariation::readAvar($sfnt, $axisCount);
            $mvar = PHPVariation::readMvar($sfnt, $axisCount);
            $os2 = self::readOs2($sfnt);

            $cff = null;
            $glyf = null;
            if ($sfnt->isOtto()) {
                $cff = PHPCff::read($sfnt, $unitsPerEm, $axisCount, $glyphCount);
            } else {
                $glyf = PHPGlyf::read($sfnt, $indexToLocFormat, $glyphCount);
            }
            $sbit = null;
            if (is_null($cff) && is_null($glyf)) {
                $sbit = PHPSbit::read($sfnt);
                if ($sbit->color) {
                    throw new TypographyException("Face {$source->index} has its glyphs as color bitmaps ('CBLC' or 'sbix'), which a face reads in stage 11.");
                }
                if ($sbit->sizes === []) {
                    throw new TypographyException("Face {$source->index} has none of the glyph tables a face reads: 'glyf' with 'loca', 'CFF ', 'CFF2', or 'EBLC' with 'EBDT' holding a strike.");
                }
            }
            // 'gvar' is not read for a 'CFF2' face, and else only when coordinates are given: a header that does not
            // hold refuses the face then, and is passed over when none are.
            $gvar = null;
            if (is_null($cff) || ! $cff->isCff2()) {
                try {
                    $gvar = PHPVariation::readGvar($sfnt, $axisCount);
                } catch (TypographyException $refusal) {
                    if ($source->variations !== []) {
                        throw $refusal;
                    }
                }
            }

            $normalized = PHPVariation::normalize($axes, $source->variations, $avar);
            $deltas = PHPVariation::mvarLineDeltas($mvar, $normalized);
            [$ascender, $descender, $lineGap] = self::lineMetrics($hheaAsc, $hheaDesc, $hheaGap, $os2, $deltas);

            return new self($source, $unitsPerEm, $glyphCount, $ascender, $descender, $lineGap, $glyf, $cff, $sbit, $gvar, $normalized);
        } catch (TypographyException $refusal) {
            throw new TypographyException("Cannot open {$source->key()}: {$refusal->getMessage()}", 0, $refusal);
        }
    }

    public function source(): FontSource
    {
        return $this->source;
    }

    public function unitsPerEm(): int
    {
        return $this->unitsPerEm;
    }

    public function glyphCount(): int
    {
        return $this->glyphCount;
    }

    public function metrics(float $size): FaceMetrics
    {
        if (! is_finite($size)) {
            throw new TypographyException("Cannot read {$this->source->key()}: The size is a finite number, got {$size}.");
        }
        if (! is_null($this->sbit)) {
            $strike = $this->sbit->sizes[$this->strike($size)];

            return new FaceMetrics((float) $strike['ascender'], (float) -$strike['descender'], 0.0);
        }
        $upem = (float) $this->unitsPerEm;

        return new FaceMetrics(
            (float) $this->ascender * $size / $upem,
            -(float) $this->descender * $size / $upem,
            (float) $this->lineGap * $size / $upem,
        );
    }

    public function sizes(): array
    {
        return is_null($this->sbit) ? [] : array_map(static fn (array $strike): float => (float) $strike['yPpem'], $this->sbit->sizes);
    }

    public function outlines(): bool
    {
        return is_null($this->sbit);
    }

    public function outline(int $glyph): ?OutlineMemory
    {
        if ($glyph < 0 || $glyph >= $this->glyphCount) {
            throw new TypographyException("Cannot read {$this->source->key()}: The face has {$this->glyphCount} glyphs; there is no glyph {$glyph}.");
        }
        if (! is_null($this->sbit)) {
            return null;
        }
        $out = new PHPOutlineBuilder();
        try {
            if (! is_null($this->cff)) {
                $this->cff->outline($this->normalized, $glyph, $out);
            } else {
                $this->glyf->outline($this->gvar, $this->normalized, $glyph, $out);
            }
        } catch (TypographyException $refusal) {
            throw new TypographyException("Cannot read {$this->source->key()}: {$refusal->getMessage()}", 0, $refusal);
        }

        return $out->memory($this->unitsPerEm * 64);
    }

    public function mask(int $glyph, float $size): ?GlyphMask
    {
        if (is_null($this->sbit)) {
            throw new TypographyException("The face {$this->source->key()} scales its outlines; it has no pixel sizes.");
        }
        $strike = $this->strike($size);
        if ($glyph < 0 || $glyph >= $this->glyphCount) {
            throw new TypographyException("Cannot read {$this->source->key()}: The face has {$this->glyphCount} glyphs; there is no glyph {$glyph}.");
        }
        try {
            $pixels = $this->sbit->glyph($strike, $glyph);
        } catch (TypographyException $refusal) {
            throw new TypographyException("Cannot read {$this->source->key()}: {$refusal->getMessage()}", 0, $refusal);
        }
        if (is_null($pixels)) {
            return null;
        }
        $memory = PHPMemory::bytes($pixels['pixels']);

        return new GlyphMask(
            PHPMemory::first($memory, 'uint8_t'), $pixels['width'], $pixels['height'], $pixels['width'],
            $pixels['left'], $pixels['top'], MaskDepth::ONE_BYTE, $pixels['full'], new PHPOwned($memory),
        );
    }

    /**
     * The index of the face's strike of a size, the first when two are.
     *
     * @throws TypographyException When the face has no strike of the size, naming the sizes it has.
     */
    private function strike(float $size): int
    {
        $strike = $this->sbit->strike($size);
        if (is_null($strike)) {
            $sizes = implode(', ', array_map(static fn (array $s): string => (string) $s['yPpem'], $this->sbit->sizes));
            throw new TypographyException("Cannot read {$this->source->key()}: The face has the sizes {$sizes}, not ".PHPNumber::general($size).'.');
        }

        return $strike;
    }

    /** @return array{fsSelection: int, typoAscender: int, typoDescender: int, typoLineGap: int, winAscent: int, winDescent: int}|null */
    private static function readOs2(PHPSfnt $sfnt): ?array
    {
        $t = $sfnt->table('OS/2');
        if (is_null($t)) {
            return null;
        }
        $version = $t->u16(0);
        if (is_null($version)) {
            return null;
        }
        $need = $version >= 5 ? 100 : ($version >= 2 ? 96 : ($version >= 1 ? 86 : 78));
        if ($t->length < $need) {
            return null;
        }

        return [
            'fsSelection' => $t->u16(62),
            'typoAscender' => $t->i16(68),
            'typoDescender' => $t->i16(70),
            'typoLineGap' => $t->i16(72),
            'winAscent' => $t->u16(74),
            'winDescent' => $t->u16(76),
        ];
    }

    /**
     * @param array{fsSelection: int, typoAscender: int, typoDescender: int, typoLineGap: int, winAscent: int, winDescent: int}|null $os2
     * @param array{int, int, int} $deltas
     * @return array{int, int, int}
     */
    private static function lineMetrics(int $hheaAsc, int $hheaDesc, int $hheaGap, ?array $os2, array $deltas): array
    {
        if (! is_null($os2) && ($os2['fsSelection'] & 128) !== 0) {
            $a = $os2['typoAscender'];
            $d = $os2['typoDescender'];
            $h = PHPFontBytes::toInt16($a - $d + $os2['typoLineGap']);
        } else {
            $a = $hheaAsc;
            $d = $hheaDesc;
            $h = PHPFontBytes::toInt16($a - $d + $hheaGap);
            if ($a === 0 && $d === 0 && ! is_null($os2)) {
                if ($os2['typoAscender'] !== 0 || $os2['typoDescender'] !== 0) {
                    $a = $os2['typoAscender'];
                    $d = $os2['typoDescender'];
                    $h = PHPFontBytes::toInt16($a - $d + $os2['typoLineGap']);
                } else {
                    $a = PHPFontBytes::toInt16($os2['winAscent']);
                    $d = PHPFontBytes::toInt16(-PHPFontBytes::toInt16($os2['winDescent']));
                    $h = PHPFontBytes::toInt16($a - $d);
                }
            }
        }
        $gap0 = PHPFontBytes::toInt16($h - $a + $d);
        $a = PHPFontBytes::toInt16($a + PHPFontBytes::toInt16($deltas[0]));
        $d = PHPFontBytes::toInt16($d + PHPFontBytes::toInt16($deltas[1]));
        $h = PHPFontBytes::toInt16($a - $d + $gap0 + PHPFontBytes::toInt16($deltas[2]));

        return [$a, $d, PHPFontBytes::toInt16($h - $a + $d)];
    }
}
