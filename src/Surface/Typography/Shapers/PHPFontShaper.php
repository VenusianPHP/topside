<?php

namespace Surface\Typography\Shapers;

use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Drivers\PHP\PHPCmap;
use Surface\Typography\Drivers\PHP\PHPFontBytes;
use Surface\Typography\Drivers\PHP\PHPGpos;
use Surface\Typography\Drivers\PHP\PHPGsub;
use Surface\Typography\Drivers\PHP\PHPHmtx;
use Surface\Typography\Drivers\PHP\PHPKern;
use Surface\Typography\Drivers\PHP\PHPOpenTypeLayout;
use Surface\Typography\Drivers\PHP\PHPUnicodeTables;
use Surface\Typography\Drivers\PHP\PHPSfnt;
use Surface\Typography\Drivers\PHP\PHPShapedBuffer;
use Surface\Typography\Drivers\PHP\PHPVariation;

/**
 * OpenType shaping in PHP, step for step as the c shaper does it: cmap with format 14's variation sequences, glyph
 * classes from GDEF or from the characters, GSUB, hmtx with HVAR, GPOS, the 'kern' table where GPOS has no 'kern'
 * feature, marks and default-ignorables, attachments, the direction's order, and the scale, with the c shaper's
 * bounds on what a font's lookups may make. Its runs live in memory of its own through FFI.
 */
final class PHPFontShaper implements FontShaper
{
    /**
     * @var array<string, array{
     *     unitsPerEm: int,
     *     axes: int,
     *     cmap: ?PHPCmap,
     *     hmtx: PHPHmtx,
     *     gdef: PHPOpenTypeLayout,
     *     gsub: ?PHPFontBytes,
     *     gpos: ?PHPFontBytes,
     *     kern: PHPKern,
     *     coords: ?list<int>,
     * }>
     */
    private array $opened = [];

    public function shape(
        string $text,
        int $from,
        int $to,
        FontSource $source,
        float $size,
        TextDirection $direction,
        ?string $script,
        string $language,
    ): ShapedRun {
        $face = $this->open($source);
        $key = $source->key();
        $len = strlen($text);
        if ($from < 0 || $from > $to || $to > $len) {
            throw new TypographyException("Cannot shape {$key}: A run is shaped from bytes inside its text: {$from} up to {$to} of {$len}.");
        }
        if (! is_null($script) && strlen($script) !== 4) {
            throw new TypographyException("Cannot shape {$key}: A script is a four-letter ISO 15924 code or null.");
        }
        if (! ($size > 0.0 && $size <= 32767.0)) {
            throw new TypographyException("Cannot shape {$key}: Size must be above 0 and at most 32767.");
        }
        $rtl = $direction === TextDirection::RIGHT_TO_LEFT;

        // The range's characters, each with the paragraph byte it starts at as its cluster.
        $cps = [];
        $clusters = [];
        $at = $from;
        while ($at < $to) {
            $clusters[] = $at;
            $cps[] = self::utf8Next($text, $at, $to);
        }
        $n = count($cps);
        $buf = new PHPShapedBuffer($n, $rtl);
        if ($n === 0) {
            return new PHPShapedRun($from, $to, 65536, $buf);
        }

        // The script: the one given, else the first of the range's characters whose script is not Common, Inherited
        // or Unknown, else Common, which is OpenType's DFLT.
        $iso = $script;
        if (is_null($iso)) {
            $iso = 'Zyyy';
            foreach ($cps as $cp) {
                $sc = PHPUnicodeTables::script($cp);
                if ($sc !== 'Zyyy' && $sc !== 'Zinh' && $sc !== 'Zzzz') {
                    $iso = $sc;
                    break;
                }
            }
        }

        // Characters to glyphs through cmap. A character followed by a variation selector takes the glyph of that
        // sequence where format 14 has it, which takes the selector in; one it does not have stays a glyph of its own,
        // and so do the selectors after the first. Each glyph's class is GDEF's for it when GDEF has a GlyphClassDef,
        // and otherwise a mark for a nonspacing mark that is not default-ignorable and a base for any other.
        $cmap = $face['cmap'];
        $gdef = $face['gdef'];
        for ($i = 0; $i < $n; $i++) {
            $cp = $cps[$i];
            $cluster = $clusters[$i];
            $ignorable = PHPUnicodeTables::ignorable($cp);
            $glyph = is_null($cmap) ? 0 : $cmap->glyph($cp);
            if ($i + 1 < $n && self::isVariationSelector($cps[$i + 1]) && ! self::isVariationSelector($cp)) {
                [$kind, $variant] = is_null($cmap) ? [0, 0] : $cmap->variation($cp, $cps[$i + 1]);
                if ($kind !== 0) {
                    $glyph = $kind === 1 ? $variant : $glyph;
                    $i++;
                }
            }
            $klass = $gdef->hasGlyphClasses()
                ? $gdef->glyphClass($glyph)
                : (PHPUnicodeTables::nonspacingMark($cp) && ! $ignorable ? 3 : 1);
            $buf->items[] = PHPShapedBuffer::glyph($glyph, $cluster, $cp, $klass, $ignorable);
        }

        // GSUB: 'rvrn' alone first, then the default features with the required one, each pass in lookup order. The
        // direction's features are 'ltra' and 'ltrm' left to right and 'rtla' right to left; 'rtlm', which applies to
        // mirrored characters, is not on.
        if (! is_null($face['gsub'])) {
            $passes = [
                [false, ['rvrn']],
                [true, ['ccmp', 'locl', 'rlig', 'rclt', 'calt', 'clig', 'liga', ...($rtl ? ['rtla'] : ['ltra', 'ltrm'])]],
            ];
            foreach ($passes as [$required, $features]) {
                $collected = PHPOpenTypeLayout::collectLookups($face['gsub'], $iso, $language, $face['coords'], $face['axes'], $required, $features);
                foreach ($collected['lookups'] as $lookup) {
                    PHPGsub::applyLookup($face['gsub'], $gdef, $buf, $lookup);
                }
            }
        }
        self::refuseStopped($buf, $n, $key);

        // Advances from hmtx and HVAR.
        foreach ($buf->items as $i => $g) {
            $buf->items[$i]['xAdvance'] = $face['hmtx']->advance($g['glyph'], $face['coords']);
        }

        // GPOS's default features in lookup order; 'kern' where the script and language have no GPOS 'kern' feature,
        // between each glyph that is not a mark and the next one that is not.
        $hasGposKern = false;
        if (! is_null($face['gpos']) && $buf->count() > 0) {
            $collected = PHPOpenTypeLayout::collectLookups(
                $face['gpos'], $iso, $language, $face['coords'], $face['axes'], true,
                ['abvm', 'blwm', 'curs', 'dist', 'kern', 'mark', 'mkmk'],
            );
            $hasGposKern = $collected['hasKern'];
            foreach ($collected['lookups'] as $lookup) {
                PHPGpos::applyLookup($face['gpos'], $gdef, $face['coords'], $buf, $lookup);
            }
        }
        self::refuseStopped($buf, $n, $key);
        $count = $buf->count();
        if (! $hasGposKern && $face['kern']->present()) {
            for ($i = 0; $i < $count; $i++) {
                if ($buf->items[$i]['klass'] === 3) {
                    continue;
                }
                $j = $i + 1;
                while ($j < $count && $buf->items[$j]['klass'] === 3) {
                    $j++;
                }
                if ($j < $count) {
                    $buf->items[$i]['xAdvance'] += $face['kern']->pair($buf->items[$i]['glyph'], $buf->items[$j]['glyph']);
                }
            }
        }

        // A mark advances nothing; with no GPOS and left to right, its offset first moves back by the advance it had,
        // so it hangs over the glyph before it. A default-ignorable character's glyph that GSUB did not change is
        // placed nowhere. Then attachments are added up.
        foreach ($buf->items as $i => $g) {
            if ($g['klass'] === 3) {
                if (is_null($face['gpos']) && ! $rtl) {
                    $g['xOffset'] -= $g['xAdvance'];
                    $g['yOffset'] -= $g['yAdvance'];
                }
                $g['xAdvance'] = 0;
                $g['yAdvance'] = 0;
            }
            if ($g['ignorable'] && ! $g['substituted']) {
                $g['xAdvance'] = $g['yAdvance'] = $g['xOffset'] = $g['yOffset'] = 0;
            }
            $buf->items[$i] = $g;
        }
        PHPGpos::resolveAttachments($buf);

        // Right to left, the run is put in drawing order, last glyph first.
        if ($rtl) {
            $buf->items = array_reverse($buf->items);
        }

        // A default-ignorable character's glyph that GSUB did not change becomes the font's space glyph, placed
        // nowhere; with no space glyph it is taken out of the run.
        $space = is_null($cmap) ? 0 : $cmap->glyph(0x20);
        $kept = [];
        foreach ($buf->items as $g) {
            if ($g['ignorable'] && ! $g['substituted']) {
                if ($space === 0) {
                    continue;
                }
                $g['glyph'] = $space;
            }
            $kept[] = $g;
        }
        $buf->items = $kept;

        // Scale into 1/65536 drawing units: s = size * 65536 rounded half away from zero, and each value
        // (|v| * s + unitsPerEm / 2) / unitsPerEm with v's sign, each in 32 bits.
        $units = $size * 65536.0;
        $whole = floor($units);
        $past = $buf->write((int) ($units - $whole >= 0.5 ? $whole + 1.0 : $whole), $face['unitsPerEm']);
        if (! is_null($past)) {
            throw new TypographyException(sprintf(
                'Cannot shape %s: At size %s glyph %d of the run is placed past what 32 bits of 1/65536 units hold.',
                $key, self::general($size), $past,
            ));
        }

        return new PHPShapedRun($from, $to, 65536, $buf);
    }

    /** Refuses a run whose buffer stopped, for a text of $n characters. */
    private static function refuseStopped(PHPShapedBuffer $buf, int $n, string $key): void
    {
        if ($buf->stop === PHPShapedBuffer::OK) {
            return;
        }
        $bound = PHPShapedBuffer::bound($n);
        $plural = $n === 1 ? '' : 's';
        throw new TypographyException($buf->stop === PHPShapedBuffer::TOO_LONG
            ? "Cannot shape {$key}: The font's substitutions make more than {$bound} glyphs of {$n} character{$plural}."
            : "Cannot shape {$key}: The font's lookups apply lookups from other lookups more than {$bound} times for {$n} character{$plural}.");
    }

    /**
     * A size as the c shaper writes it, C's %g: six significant digits with no trailing zeros, with an exponent of at
     * least two digits where it is below -4 or above 5.
     */
    private static function general(float $size): string
    {
        [$mantissa, $exponent] = explode('e', sprintf('%.5e', $size));
        $exponent = (int) $exponent;
        $trim = static fn (string $digits): string => str_contains($digits, '.') ? rtrim(rtrim($digits, '0'), '.') : $digits;
        if ($exponent < -4 || $exponent > 5) {
            return $trim($mantissa).sprintf('e%s%02d', $exponent < 0 ? '-' : '+', abs($exponent));
        }

        return $trim(sprintf('%.'.(5 - $exponent).'f', $size));
    }

    /**
     * @return array{
     *     unitsPerEm: int,
     *     axes: int,
     *     cmap: ?PHPCmap,
     *     hmtx: PHPHmtx,
     *     gdef: PHPOpenTypeLayout,
     *     gsub: ?PHPFontBytes,
     *     gpos: ?PHPFontBytes,
     *     kern: PHPKern,
     *     coords: ?list<int>,
     * }
     */
    private function open(FontSource $source): array
    {
        $key = $source->key();
        if (isset($this->opened[$key])) {
            return $this->opened[$key];
        }
        if ($source->index < 0 || $source->index > 0xFFFFFFFF) {
            throw new TypographyException("Cannot open {$key}: Face index {$source->index} is out of range.");
        }

        try {
            $face = self::read($source);
        } catch (TypographyException $refusal) {
            throw new TypographyException("Cannot open {$key}: {$refusal->getMessage()}", 0, $refusal);
        }

        return $this->opened[$key] = $face;
    }

    /**
     * The tables of a source's face, read as the c shaper reads them, with the same refusals.
     *
     * @return array{
     *     unitsPerEm: int,
     *     axes: int,
     *     cmap: ?PHPCmap,
     *     hmtx: PHPHmtx,
     *     gdef: PHPOpenTypeLayout,
     *     gsub: ?PHPFontBytes,
     *     gpos: ?PHPFontBytes,
     *     kern: PHPKern,
     *     coords: ?list<int>,
     * }
     */
    private static function read(FontSource $source): array
    {
        // Read through PHP's streams, as the c shaper reads; a file that cannot be opened is refused below, not warned of.
        set_error_handler(static fn (): bool => true);
        try {
            $bytes = file_get_contents($source->path);
        } finally {
            restore_error_handler();
        }
        if ($bytes === false) {
            throw new TypographyException("The file {$source->path} could not be opened.");
        }
        $sfnt = PHPSfnt::open(PHPFontBytes::of($bytes), $source->index);
        $head = $sfnt->table('head');
        if (is_null($head)) {
            throw new TypographyException("The face has no 'head' table.");
        }
        $unitsPerEm = $head->u16(18);
        if (is_null($unitsPerEm) || is_null($head->u16(44)) || is_null($head->i16(50))) {
            throw new TypographyException("The 'head' table is {$head->length} bytes, short of the 54 it holds.");
        }
        if ($unitsPerEm < 16 || $unitsPerEm > 16384) {
            throw new TypographyException("The 'head' table's units per em, {$unitsPerEm}, lies outside 16 to 16384.");
        }
        $maxp = $sfnt->table('maxp');
        if (is_null($maxp)) {
            throw new TypographyException("The face has no 'maxp' table.");
        }
        if (is_null($maxp->u16(4))) {
            throw new TypographyException("The 'maxp' table is {$maxp->length} bytes, short of the 6 its glyph count needs.");
        }
        $hhea = $sfnt->table('hhea');
        if (is_null($hhea)) {
            throw new TypographyException("The face has no 'hhea' table.");
        }
        $longMetrics = $hhea->u16(34);
        if (is_null($longMetrics)) {
            throw new TypographyException("The 'hhea' table is {$hhea->length} bytes, short of the 36 it holds.");
        }
        $axes = PHPVariation::readFvar($sfnt);
        $avar = PHPVariation::readAvar($sfnt, count($axes));
        $coords = PHPVariation::normalize($axes, $source->variations, $avar);

        return [
            'unitsPerEm' => $unitsPerEm,
            'axes' => count($axes),
            'cmap' => PHPCmap::read($sfnt),
            'hmtx' => PHPHmtx::read($sfnt, $longMetrics, count($axes)),
            'gdef' => PHPOpenTypeLayout::readGdef($sfnt, count($axes)),
            'gsub' => $sfnt->table('GSUB'),
            'gpos' => $sfnt->table('GPOS'),
            'kern' => PHPKern::read($sfnt),
            'coords' => $coords,
        ];
    }

    private static function utf8Next(string $text, int &$at, int $end): int
    {
        $b0 = ord($text[$at++]);
        if ($b0 < 0x80) {
            return $b0;
        }
        if (($b0 & 0xE0) === 0xC0 && $at < $end) {
            $b1 = ord($text[$at]);
            if (($b1 & 0xC0) === 0x80) {
                $cp = (($b0 & 0x1F) << 6) | ($b1 & 0x3F);
                if ($cp >= 0x80) {
                    $at++;

                    return $cp;
                }
            }

            return 0xFFFD;
        }
        if (($b0 & 0xF0) === 0xE0 && $at + 1 < $end) {
            $b1 = ord($text[$at]);
            $b2 = ord($text[$at + 1]);
            if (($b1 & 0xC0) === 0x80 && ($b2 & 0xC0) === 0x80) {
                $cp = (($b0 & 0x0F) << 12) | (($b1 & 0x3F) << 6) | ($b2 & 0x3F);
                if ($cp >= 0x800 && ! ($cp >= 0xD800 && $cp <= 0xDFFF)) {
                    $at += 2;

                    return $cp;
                }
            }

            return 0xFFFD;
        }
        if (($b0 & 0xF8) === 0xF0 && $at + 2 < $end) {
            $b1 = ord($text[$at]);
            $b2 = ord($text[$at + 1]);
            $b3 = ord($text[$at + 2]);
            if (($b1 & 0xC0) === 0x80 && ($b2 & 0xC0) === 0x80 && ($b3 & 0xC0) === 0x80) {
                $cp = (($b0 & 0x07) << 18) | (($b1 & 0x3F) << 12) | (($b2 & 0x3F) << 6) | ($b3 & 0x3F);
                if ($cp >= 0x10000 && $cp <= 0x10FFFF) {
                    $at += 3;

                    return $cp;
                }
            }

            return 0xFFFD;
        }

        return 0xFFFD;
    }

    private static function isVariationSelector(int $cp): bool
    {
        return ($cp >= 0xFE00 && $cp <= 0xFE0F)
            || ($cp >= 0xE0100 && $cp <= 0xE01EF)
            || ($cp >= 0x180B && $cp <= 0x180D)
            || $cp === 0x180F;
    }
}
