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
use Surface\Typography\Drivers\PHP\PHPScriptTable;
use Surface\Typography\Drivers\PHP\PHPSfnt;
use Surface\Typography\Drivers\PHP\PHPShapedBuffer;
use Surface\Typography\Drivers\PHP\PHPVariation;

/**
 * Pure-PHP OpenType shaper (cmap + format 14 UVS, hmtx + HVAR, GDEF, all 8 GSUB lookup types, all 9 GPOS lookup types,
 * and OpenType/Apple kern fallback), matching the 'c' driver bit for bit without loading any C extension.
 */
final class PHPFontShaper implements FontShaper
{
    /**
     * @var array<string, array{
     *     unitsPerEm: int,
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
        $len = strlen($text);
        if ($from < 0 || $from > $to || $to > $len) {
            throw new TypographyException("A run is shaped from bytes inside its text: {$from} up to {$to} of {$len}.");
        }
        if (! is_finite($size) || $size <= 0.0 || $size > 32767.0) {
            throw new TypographyException('Size must be above 0 and at most 32767.');
        }

        $buf = new PHPShapedBuffer(max(1, $to - $from));
        if ($from === $to) {
            return new PHPShapedRun($from, $to, 65536, $buf);
        }

        // Decode UTF-8 scalar values in [$from, $to), recording paragraph byte cluster for each.
        $cps = [];
        $clusters = [];
        $at = $from;
        while ($at < $to) {
            $start = $at;
            $cps[] = self::utf8Next($text, $at, $to);
            $clusters[] = $start;
        }

        // Resolve ISO 15924 script: caller-supplied or first non-Common/Inherited/Unknown codepoint.
        $isoScript = (! is_null($script) && strlen($script) === 4) ? $script : null;
        if (is_null($isoScript)) {
            $isoScript = 'Latn';
            foreach ($cps as $cp) {
                $sc = PHPScriptTable::script($cp);
                if ($sc !== 'Zyyy' && $sc !== 'Zinh' && $sc !== 'Zzzz') {
                    $isoScript = $sc;
                    break;
                }
            }
        }

        // Map codepoints through cmap (including format 14 UVS).
        $cmap = $face['cmap'];
        $nCp = count($cps);
        for ($i = 0; $i < $nCp; $i++) {
            $cluster = $clusters[$i];
            $gid = 0;
            if (! is_null($cmap)) {
                if ($i + 1 < $nCp && self::isVariationSelector($cps[$i + 1])) {
                    [$kind, $vgid] = $cmap->variation($cps[$i], $cps[$i + 1]);
                    if ($kind === 1) {
                        $gid = $vgid;
                        $i++;
                    } elseif ($kind === 2) {
                        $gid = $cmap->glyph($cps[$i]);
                        $i++;
                    } else {
                        $gid = $cmap->glyph($cps[$i]);
                    }
                } else {
                    $gid = $cmap->glyph($cps[$i]);
                }
            }
            $buf->push($gid, $cluster);
        }

        $rtl = $direction === TextDirection::RIGHT_TO_LEFT;

        // Apply GSUB lookups for default features.
        if (! is_null($face['gsub']) && $buf->count > 0) {
            $gsubFeats = [
                'rvrn', 'ccmp', 'locl', 'rlig', 'rclt', 'calt', 'clig', 'liga',
                $rtl ? 'rtla' : 'ltra',
                $rtl ? 'rtlm' : 'ltrm',
            ];
            $collected = PHPOpenTypeLayout::collectLookups($face['gsub'], $isoScript, $language, $gsubFeats);
            if ($collected['lookups'] !== []) {
                PHPGsub::apply($face['gsub'], $face['gdef'], $buf, $collected['lookups']);
            }
        }

        // Nominal horizontal advances from hmtx + HVAR.
        for ($i = 0; $i < $buf->count; $i++) {
            $buf->xAdvances[$i] = $face['hmtx']->advance((int) $buf->glyphs[$i], $face['coords']);
        }

        // Apply GPOS lookups, or fall back to legacy kern when no GPOS kern feature exists.
        $hasGposKern = false;
        if (! is_null($face['gpos']) && $buf->count > 0) {
            $gposFeats = ['abvm', 'blwm', 'curs', 'dist', 'kern', 'mark', 'mkmk'];
            $collected = PHPOpenTypeLayout::collectLookups($face['gpos'], $isoScript, $language, $gposFeats);
            $hasGposKern = $collected['hasKern'];
            if ($collected['lookups'] !== []) {
                PHPGpos::apply($face['gpos'], $face['gdef'], $buf, $collected['lookups'], $face['coords']);
            }
            PHPGpos::resolveAttachments($buf);
        }

        if (! $hasGposKern && $buf->count > 1) {
            for ($i = 0; $i + 1 < $buf->count; $i++) {
                $kv = $face['kern']->pair((int) $buf->glyphs[$i], (int) $buf->glyphs[$i + 1]);
                if ($kv !== 0) {
                    $buf->xAdvances[$i] = (int) $buf->xAdvances[$i] + $kv;
                }
            }
        }

        // Visual left-to-right order for RTL runs.
        if ($rtl && $buf->count > 1) {
            $buf->reverse();
        }

        // Scale font units to 1/65536 drawing units using the exact same mulDiv as ext-letters.
        $scale = (int) round($size * 65536.0);
        $upem = $face['unitsPerEm'];
        for ($i = 0; $i < $buf->count; $i++) {
            $buf->xAdvances[$i] = PHPFontBytes::mulDiv((int) $buf->xAdvances[$i], $scale, $upem);
            $buf->yAdvances[$i] = PHPFontBytes::mulDiv((int) $buf->yAdvances[$i], $scale, $upem);
            $buf->xOffsets[$i] = PHPFontBytes::mulDiv((int) $buf->xOffsets[$i], $scale, $upem);
            $buf->yOffsets[$i] = PHPFontBytes::mulDiv((int) $buf->yOffsets[$i], $scale, $upem);
        }

        return new PHPShapedRun($from, $to, 65536, $buf);
    }

    /**
     * @return array{
     *     unitsPerEm: int,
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
        $sfnt = PHPSfnt::open(PHPFontBytes::readFile($source->path), $source->index);
        $head = $sfnt->table('head');
        $hhea = $sfnt->table('hhea');
        $maxp = $sfnt->table('maxp');
        if (is_null($head) || is_null($hhea) || is_null($maxp)) {
            throw new TypographyException("Cannot open {$key}: missing head, hhea or maxp table.");
        }
        $unitsPerEm = $head->u16(18);
        $numHMetrics = $hhea->u16(34);
        $numGlyphs = $maxp->u16(4);
        if (is_null($unitsPerEm) || $unitsPerEm < 16 || $unitsPerEm > 16384 || is_null($numHMetrics) || is_null($numGlyphs)) {
            throw new TypographyException("Cannot open {$key}: invalid head, hhea or maxp table.");
        }

        $axes = PHPVariation::readFvar($sfnt);
        $avar = PHPVariation::readAvar($sfnt, count($axes));
        $coords = PHPVariation::normalize($axes, $source->variations, $avar);

        return $this->opened[$key] = [
            'unitsPerEm' => $unitsPerEm,
            'cmap' => PHPCmap::read($sfnt),
            'hmtx' => PHPHmtx::read($sfnt, $numHMetrics, count($axes)),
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
