<?php

namespace Surface\Typography\Faces;

use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FaceMetrics;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\Typography\Drivers\PHP\PHPCff;
use Surface\Typography\Drivers\PHP\PHPFontBytes;
use Surface\Typography\Drivers\PHP\PHPGlyf;
use Surface\Typography\Drivers\PHP\PHPOutlineBuilder;
use Surface\Typography\Drivers\PHP\PHPSfnt;
use Surface\Typography\Drivers\PHP\PHPVariation;

/**
 * A face opened in pure PHP: reads head, maxp, hhea, OS/2, fvar, avar, MVAR, gvar, glyf+loca, CFF and CFF2 using the
 * same integer steps as ext-letters' LetterFace, writing outlines directly into FFI memory as 26.6 coordinates.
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
            if (is_null($cff) && is_null($glyf)) {
                throw new TypographyException("Face {$source->index} has none of the glyph tables a face reads: 'glyf' with 'loca', 'CFF ' or 'CFF2'.");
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

            return new self($source, $unitsPerEm, $glyphCount, $ascender, $descender, $lineGap, $glyf, $cff, $gvar, $normalized);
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
        $upem = (float) $this->unitsPerEm;

        return new FaceMetrics(
            (float) $this->ascender * $size / $upem,
            -(float) $this->descender * $size / $upem,
            (float) $this->lineGap * $size / $upem,
        );
    }

    public function sizes(): array
    {
        return [];
    }

    public function outlines(): bool
    {
        return true;
    }

    public function outline(int $glyph): ?OutlineMemory
    {
        if ($glyph < 0 || $glyph >= $this->glyphCount) {
            throw new TypographyException("Cannot read {$this->source->key()}: The face has {$this->glyphCount} glyphs; there is no glyph {$glyph}.");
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
        throw new TypographyException("The face {$this->source->key()} scales its outlines; it has no pixel sizes.");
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
