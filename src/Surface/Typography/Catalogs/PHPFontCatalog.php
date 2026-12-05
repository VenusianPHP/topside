<?php

namespace Surface\Typography\Catalogs;

use Closure;
use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Drivers\PHP\PHPCmap;
use Surface\Typography\Drivers\PHP\PHPFontBytes;
use Surface\Typography\Drivers\PHP\PHPName;
use Surface\Typography\Drivers\PHP\PHPSbit;
use Surface\Typography\Drivers\PHP\PHPSfnt;
use Surface\Typography\Drivers\PHP\PHPVariation;

/**
 * Pure-PHP OpenType font catalog over typography.files: reads name, OS/2, head, fvar and cmap, and the strikes of a
 * face with no outlines, with the exact same matching, covering and describe rules as ext-letters' LetterCatalog. Files and directories are read through PHP's
 * streams, so open_basedir holds; a directory is walked by name in byte order and entered once in a walk.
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
     *     ranges: list<array{int, int}>,
     *     sizes: list<int>
     * }>
     */
    private array $entries = [];

    /** @param list<string> $files */
    public function __construct(array $files = [])
    {
        foreach ($files as $path) {
            if (! is_string($path) || $path === '' || str_contains($path, "\0")) {
                throw new TypographyException('Each catalog path is a string that is not empty and has no NUL byte.');
            }
        }
        foreach ($files as $path) {
            $this->add($path);
        }
    }

    public function match(FontRequest $request, float $size): FontSource
    {
        self::checkSize($size);
        foreach (self::asked($request) as $want) {
            $best = null;
            $bestZd = 0.0;
            $bestWd = 0.0;
            $bestWght = 0.0;
            $bestSd = 0;

            foreach ($this->entries as $entry) {
                if ($entry['familyLower'] !== $want) {
                    continue;
                }
                $zd = self::sizeDistance($entry, $size);
                [$wd, $clamped] = self::weightDistance($entry, $request->weight);
                $sd = self::slantDistance($request->slant, $entry['slant']);
                if (is_null($best) || $zd < $bestZd || ($zd === $bestZd && ($wd < $bestWd || ($wd === $bestWd && $sd < $bestSd)))) {
                    $best = $entry;
                    $bestZd = $zd;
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

    public function covering(FontRequest $request, float $size, int $codepoint, int $skip = 0): ?FontSource
    {
        self::checkSize($size);
        if ($codepoint < 0 || $codepoint > 0x10FFFF) {
            throw new TypographyException("Codepoint {$codepoint} lies outside 0 to 0x10FFFF.");
        }
        if ($skip < 0) {
            throw new TypographyException("Skip {$skip} cannot be negative.");
        }
        $wanted = self::asked($request);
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
                'zd' => self::sizeDistance($entry, $size),
                'wd' => $wd,
                'wght' => $clamped,
                'sd' => self::slantDistance($request->slant, $entry['slant']),
            ];
        }
        if (count($rows) <= $skip) {
            return null;
        }
        usort($rows, static fn (array $a, array $b): int => $a['famRank'] <=> $b['famRank']
            ?: $a['zd'] <=> $b['zd']
            ?: $a['wd'] <=> $b['wd']
            ?: $a['sd'] <=> $b['sd']
            ?: $a['idx'] <=> $b['idx']);

        $hit = $this->entries[$rows[$skip]['idx']];

        return new FontSource($hit['path'], $hit['index'], $hit['hasWght'] ? ['wght' => $rows[$skip]['wght']] : []);
    }

    public function describe(FontSource $source): FontRequest
    {
        if ($source->index > 0xFFFFFFFF || str_contains($source->path, "\0")) {
            throw new TypographyException("Cannot describe {$source->key()}: a face is a path with no NUL byte and an index from 0 to 4294967295.");
        }
        foreach ($this->entries as $entry) {
            if ($entry['index'] === $source->index && $entry['path'] === $source->path) {
                return new FontRequest([$entry['family']], $entry['weight'], $entry['slant']);
            }
        }
        try {
            $bytes = self::read($source->path);
            if (is_null($bytes)) {
                throw new TypographyException("The file {$source->path} could not be opened.");
            }
            $sfnt = PHPSfnt::open(PHPFontBytes::of($bytes), $source->index);
            $macStyle = self::macStyle($sfnt);
            $family = PHPName::family($sfnt);
            [$weight, $slant] = self::extractWeightSlant($sfnt, $macStyle);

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

    /** Indexes one path of the constructor: a directory walked, or a file that must be a font. */
    private function add(string $path): void
    {
        $stat = self::quietly(static fn (): array|false => stat($path));
        if ($stat === false) {
            throw new TypographyException("The file {$path} could not be opened.");
        }
        if (($stat['mode'] & 0170000) === 0040000) {
            $walk = [];
            self::entered($walk, $stat);
            $this->addDir($path, $walk);

            return;
        }
        $bytes = self::read($path);
        if (is_null($bytes)) {
            throw new TypographyException("The file {$path} could not be opened.");
        }
        $this->addBytes($path, $bytes, true);
    }

    /**
     * Indexes every font file under a directory, by name in byte order, a subdirectory where its name falls. A file
     * that cannot be opened or is no font is passed over; a directory this walk entered already is not entered again.
     *
     * @param array<string, true> $walk the directories the walk has entered, by device and inode
     */
    private function addDir(string $dir, array &$walk): void
    {
        $handle = self::quietly(static fn (): mixed => opendir($dir));
        if ($handle === false) {
            throw new TypographyException("The directory {$dir} could not be opened.");
        }
        $names = [];
        while (($name = readdir($handle)) !== false) {
            if ($name !== '.' && $name !== '..') {
                $names[] = $name;
            }
        }
        closedir($handle);
        usort($names, strcmp(...));
        $prefix = $dir === '' || ! str_ends_with($dir, '/') ? $dir.'/' : $dir;
        foreach ($names as $name) {
            $child = $prefix.$name;
            $stat = self::quietly(static fn (): array|false => stat($child));
            if ($stat === false) {
                continue;
            }
            $type = $stat['mode'] & 0170000;
            if ($type === 0040000) {
                if (! self::entered($walk, $stat)) {
                    $this->addDir($child, $walk);
                }
            } elseif ($type === 0100000) {
                $bytes = self::read($child);
                if (! is_null($bytes)) {
                    $this->addBytes($child, $bytes, false);
                }
            }
        }
    }

    /**
     * Indexes each face of a file's bytes that has a glyph table a face reads, a 'head' and a family name; a face with
     * no outlines is kept with the pixels per em of its strikes, and passed over when it has none or they are in
     * color, as a face would refuse it. A file that
     * is no OpenType font or collection, or a collection whose bytes cannot hold the faces it says it has, is refused
     * when it was given ($strict) and passed over when it was found in a directory.
     */
    private function addBytes(string $path, string $bytes, bool $strict): void
    {
        $file = PHPFontBytes::of($bytes);
        $magic = $file->u32(0);
        if (is_null($magic) || ! in_array($magic, [0x00010000, 0x4F54544F, 0x74727565, 0x74797031, 0x74746366], true)) {
            if ($strict) {
                throw new TypographyException("'{$path}' is not an OpenType font or collection.");
            }

            return;
        }
        try {
            $faces = PHPSfnt::faceCount($file);
        } catch (TypographyException $refusal) {
            if ($strict) {
                throw $refusal;
            }

            return;
        }
        for ($i = 0; $i < $faces; $i++) {
            try {
                $sfnt = PHPSfnt::open($file, $i);
                $outlines = (! is_null($sfnt->table('glyf')) && ! is_null($sfnt->table('loca')))
                    || ! is_null($sfnt->table('CFF '))
                    || ! is_null($sfnt->table('CFF2'));
                $sizes = [];
                if (! $outlines) {
                    $sbit = PHPSbit::read($sfnt);
                    if ($sbit->color || $sbit->sizes === []) {
                        continue;
                    }
                    $sizes = array_column($sbit->sizes, 'yPpem');
                }
                $macStyle = self::macStyle($sfnt);
                $family = PHPName::family($sfnt);
            } catch (TypographyException) {
                continue;
            }
            [$weight, $slant] = self::extractWeightSlant($sfnt, $macStyle);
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
                $hasWght = false;
            }
            $cmap = PHPCmap::read($sfnt);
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
                'ranges' => is_null($cmap) ? [] : $cmap->ranges(),
                'sizes' => $sizes,
            ];
        }
    }

    /** The bytes of the file at a path, read through PHP's streams; null when it cannot be opened. */
    private static function read(string $path): ?string
    {
        $stream = self::quietly(static fn (): mixed => fopen($path, 'rb'));
        if ($stream === false) {
            return null;
        }
        $bytes = self::quietly(static fn (): string|false => stream_get_contents($stream));
        fclose($stream);

        return $bytes === false ? '' : $bytes;
    }

    /**
     * What a stream call answers, its warnings unraised: a path that cannot be opened or stat()ed is answered by the
     * call's false, as the C's stream calls answer it.
     *
     * @template T
     *
     * @param Closure(): T $call
     * @return T
     */
    private static function quietly(Closure $call): mixed
    {
        set_error_handler(static fn (): bool => true);
        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Whether a walk has entered the directory of this stat() already, by its device and inode; if not, it is now
     * counted as entered.
     *
     * @param array<string, true> $walk
     * @param array{dev: int, ino: int} $stat
     */
    private static function entered(array &$walk, array $stat): bool
    {
        $key = $stat['dev'].':'.$stat['ino'];
        if (isset($walk[$key])) {
            return true;
        }
        $walk[$key] = true;

        return false;
    }

    /**
     * The 'head' table's macStyle, refused as ext-letters' head reader refuses a face: no 'head', one short of the
     * fields it reads, or units per em outside 16 to 16384.
     */
    private static function macStyle(PHPSfnt $sfnt): int
    {
        $head = $sfnt->table('head');
        if (is_null($head)) {
            throw new TypographyException("The face has no 'head' table.");
        }
        $upem = $head->u16(18);
        $macStyle = $head->u16(44);
        if (is_null($upem) || is_null($macStyle) || is_null($head->i16(50))) {
            throw new TypographyException("The 'head' table is {$head->length} bytes, short of the 54 it holds.");
        }
        if ($upem < 16 || $upem > 16384) {
            throw new TypographyException("The 'head' table's units per em, {$upem}, lies outside 16 to 16384.");
        }

        return $macStyle;
    }

    /**
     * The families a request asks for, in ASCII lower case, as the c catalog compares a family byte by byte, ASCII
     * letters in either case.
     *
     * @return list<string>
     */
    private static function asked(FontRequest $request): array
    {
        return array_map(strtolower(...), $request->families);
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

    /** @throws TypographyException When the size is not a finite number above 0. */
    private static function checkSize(float $size): void
    {
        if (! is_finite($size) || $size <= 0.0) {
            throw new TypographyException("A font's size is a finite number above 0, got ".(is_nan($size) ? 'NAN' : $size).'.');
        }
    }

    /**
     * How far the nearest of a face's sizes is from the size: 0 for a face that scales, which has every size.
     *
     * @param array{sizes: list<int>} $entry
     */
    private static function sizeDistance(array $entry, float $size): float
    {
        $nearest = 0.0;
        foreach ($entry['sizes'] as $i => $has) {
            $distance = abs($has - $size);
            if ($i === 0 || $distance < $nearest) {
                $nearest = $distance;
            }
        }

        return $nearest;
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
