<?php

namespace Surface\Typography\Catalogs;

use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Drivers\PHP\PHPCmap;
use Surface\Typography\Drivers\PHP\PHPFontBytes;
use Surface\Typography\Drivers\PHP\PHPName;
use Surface\Typography\Drivers\PHP\PHPSfnt;
use Surface\Typography\Drivers\PHP\PHPVariation;

/**
 * Pure-PHP OpenType font catalog over typography.files: reads name, OS/2, head, fvar and cmap with the exact same
 * matching, covering and describe rules as ext-letters' LetterCatalog.
 */
final class PHPFontCatalog implements FontCatalog
{
    /**
     * @var list<array{
     *     path: string,
     *     index: int,
     *     family: string,
     *     familyLower: string,
     *     weight: int,
     *     slant: FontSlant,
     *     hasWght: bool,
     *     wghtMin: float,
     *     wghtDef: float,
     *     wghtMax: float,
     *     ranges: list<array{int, int}>
     * }>
     */
    private array $entries = [];

    /** @param list<string> $files */
    public function __construct(array $files = [])
    {
        foreach ($files as $path) {
            if (! is_string($path) || $path === '') {
                throw new TypographyException('Each catalog path must be a non-empty string.');
            }
            $this->add($path);
        }
    }

    public function match(FontRequest $request): FontSource
    {
        foreach ($request->families as $family) {
            $want = strtolower($family);
            $best = null;
            $bestWd = 0.0;
            $bestWght = 0.0;
            $bestSd = 0;

            foreach ($this->entries as $entry) {
                if ($entry['familyLower'] !== $want) {
                    continue;
                }
                [$wd, $clamped] = self::weightDistance($entry, $request->weight);
                $sd = self::slantDistance($request->slant, $entry['slant']);
                if (is_null($best) || $wd < $bestWd || ($wd === $bestWd && $sd < $bestSd)) {
                    $best = $entry;
                    $bestWd = $wd;
                    $bestWght = $clamped;
                    $bestSd = $sd;
                }
            }
            if (! is_null($best)) {
                return new FontSource($best['path'], $best['index'], $best['hasWght'] ? ['wght' => $bestWght] : []);
            }
        }

        $listed = $this->families();
        throw new TypographyException(sprintf(
            'The catalog has no face of %s; the families it has are %s.',
            implode(', ', $request->families),
            $listed === [] ? 'none' : implode(', ', $listed),
        ));
    }

    public function covering(FontRequest $request, int $codepoint, int $skip = 0): ?FontSource
    {
        if ($codepoint < 0 || $codepoint > 0x10FFFF) {
            throw new TypographyException("Codepoint {$codepoint} lies outside 0 to 0x10FFFF.");
        }
        if ($skip < 0) {
            throw new TypographyException("Skip {$skip} cannot be negative.");
        }
        $wanted = array_map('strtolower', $request->families);
        $nFamilies = count($wanted);
        $rows = [];
        foreach ($this->entries as $idx => $entry) {
            if (! PHPCmap::rangesHave($entry['ranges'], $codepoint)) {
                continue;
            }
            $rank = array_search($entry['familyLower'], $wanted, true);
            $famRank = $rank === false ? $nFamilies : $rank;
            [$wd, $clamped] = self::weightDistance($entry, $request->weight);
            $rows[] = [
                'idx' => $idx,
                'famRank' => $famRank,
                'wd' => $wd,
                'wght' => $clamped,
                'sd' => self::slantDistance($request->slant, $entry['slant']),
            ];
        }
        if (count($rows) <= $skip) {
            return null;
        }
        usort($rows, static fn (array $a, array $b): int => $a['famRank'] <=> $b['famRank']
            ?: $a['wd'] <=> $b['wd']
            ?: $a['sd'] <=> $b['sd']
            ?: $a['idx'] <=> $b['idx']);

        $hit = $this->entries[$rows[$skip]['idx']];

        return new FontSource($hit['path'], $hit['index'], $hit['hasWght'] ? ['wght' => $rows[$skip]['wght']] : []);
    }

    public function describe(FontSource $source): FontRequest
    {
        foreach ($this->entries as $entry) {
            if ($entry['index'] === $source->index && $entry['path'] === $source->path) {
                return new FontRequest([$entry['family']], $entry['weight'], $entry['slant']);
            }
        }
        try {
            $file = PHPFontBytes::readFile($source->path);
            $sfnt = PHPSfnt::open($file, $source->index);
            $head = $sfnt->table('head');
            if (is_null($head) || is_null($head->u16(18)) || is_null($head->u16(44)) || is_null($head->i16(50))) {
                throw new TypographyException("The face has no valid 'head' table.");
            }
            $family = PHPName::family($sfnt);
            [$weight, $slant] = self::extractWeightSlant($sfnt, $head->u16(44));

            return new FontRequest([$family], $weight, $slant);
        } catch (TypographyException $refusal) {
            throw new TypographyException("Cannot describe {$source->key()}: {$refusal->getMessage()}", 0, $refusal);
        }
    }

    /** @return list<string> */
    private function families(): array
    {
        $set = [];
        foreach ($this->entries as $entry) {
            $set[$entry['family']] = true;
        }
        $list = array_keys($set);
        sort($list, SORT_STRING);

        return $list;
    }

    private function add(string $path): void
    {
        if (! file_exists($path)) {
            throw new TypographyException("Cannot read '{$path}': no such file or directory.");
        }
        if (is_dir($path)) {
            $this->addDir($path);

            return;
        }
        $this->addFile($path, true);
    }

    private function addDir(string $dir): void
    {
        $items = @scandir($dir);
        if ($items === false) {
            throw new TypographyException("Cannot open directory '{$dir}'.");
        }
        sort($items, SORT_STRING);
        $prefix = rtrim($dir, '/').'/';
        foreach ($items as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $child = $prefix.$name;
            if (is_dir($child)) {
                $this->addDir($child);
            } elseif (is_file($child)) {
                $this->addFile($child, false);
            }
        }
    }

    private function addFile(string $path, bool $strict): void
    {
        try {
            $file = PHPFontBytes::readFile($path);
        } catch (TypographyException $refusal) {
            if ($strict) {
                throw $refusal;
            }

            return;
        }
        $magic = $file->u32(0);
        if (is_null($magic) || ! in_array($magic, [0x00010000, 0x4F54544F, 0x74727565, 0x74797031, 0x74746366], true)) {
            if ($strict) {
                throw new TypographyException("'{$path}' is not an OpenType font or collection.");
            }

            return;
        }
        try {
            $faces = $magic === 0x74746366 ? ($file->u32(8) ?? 0) : 1;
        } catch (TypographyException $refusal) {
            if ($strict) {
                throw $refusal;
            }

            return;
        }
        for ($i = 0; $i < $faces; $i++) {
            try {
                $sfnt = PHPSfnt::open($file, $i);
                $head = $sfnt->table('head');
                if (is_null($head) || is_null($head->u16(18)) || is_null($head->u16(44)) || is_null($head->i16(50))) {
                    continue;
                }
                $upem = $head->u16(18);
                if ($upem < 16 || $upem > 16384) {
                    continue;
                }
                $family = PHPName::family($sfnt);
                [$weight, $slant] = self::extractWeightSlant($sfnt, $head->u16(44));
                $hasWght = false;
                $wghtMin = 0.0;
                $wghtDef = 0.0;
                $wghtMax = 0.0;
                try {
                    foreach (PHPVariation::readFvar($sfnt) as $axis) {
                        if ($axis['tag'] === 0x77676874) {
                            $hasWght = true;
                            $wghtMin = $axis['minimum'] / 65536.0;
                            $wghtDef = $axis['def'] / 65536.0;
                            $wghtMax = $axis['maximum'] / 65536.0;
                            break;
                        }
                    }
                } catch (TypographyException) {
                }
                $cmap = PHPCmap::read($sfnt);
                $ranges = is_null($cmap) ? [] : $cmap->ranges();
                $this->entries[] = [
                    'path' => $path,
                    'index' => $i,
                    'family' => $family,
                    'familyLower' => strtolower($family),
                    'weight' => $weight,
                    'slant' => $slant,
                    'hasWght' => $hasWght,
                    'wghtMin' => $wghtMin,
                    'wghtDef' => $wghtDef,
                    'wghtMax' => $wghtMax,
                    'ranges' => $ranges,
                ];
            } catch (TypographyException) {
                continue;
            }
        }
    }

    /** @return array{int, FontSlant} */
    private static function extractWeightSlant(PHPSfnt $sfnt, int $macStyle): array
    {
        $os2 = $sfnt->table('OS/2');
        $os2Ok = false;
        $weightClass = 0;
        $fsSelection = 0;
        if (! is_null($os2)) {
            $ver = $os2->u16(0);
            if (! is_null($ver)) {
                $need = $ver >= 5 ? 100 : ($ver >= 2 ? 96 : ($ver >= 1 ? 86 : 78));
                if ($os2->length >= $need) {
                    $os2Ok = true;
                    $weightClass = $os2->u16(4);
                    $fsSelection = $os2->u16(62);
                }
            }
        }
        $weight = $os2Ok && $weightClass > 0 ? max(1, min(1000, $weightClass)) : 400;
        if ($os2Ok && ($fsSelection & 0x0200) !== 0) {
            $slant = FontSlant::OBLIQUE;
        } elseif ($os2Ok && ($fsSelection & 0x0001) !== 0) {
            $slant = FontSlant::ITALIC;
        } elseif (($macStyle & 0x0002) !== 0) {
            $slant = FontSlant::ITALIC;
        } else {
            $slant = FontSlant::UPRIGHT;
        }

        return [$weight, $slant];
    }

    private static function slantDistance(FontSlant $req, FontSlant $got): int
    {
        if ($req === $got) {
            return 0;
        }
        if (($req === FontSlant::ITALIC && $got === FontSlant::OBLIQUE)
            || ($req === FontSlant::OBLIQUE && $got === FontSlant::ITALIC)) {
            return 1;
        }

        return 2;
    }

    /**
     * @param array{weight: int, hasWght: bool, wghtMin: float, wghtMax: float} $entry
     * @return array{float, float}
     */
    private static function weightDistance(array $entry, int $reqWeight): array
    {
        $rw = (float) $reqWeight;
        if ($entry['hasWght']) {
            if ($rw < $entry['wghtMin']) {
                return [$entry['wghtMin'] - $rw, $entry['wghtMin']];
            }
            if ($rw > $entry['wghtMax']) {
                return [$rw - $entry['wghtMax'], $entry['wghtMax']];
            }

            return [0.0, $rw];
        }

        return [abs((float) $entry['weight'] - $rw), (float) $entry['weight']];
    }
}
