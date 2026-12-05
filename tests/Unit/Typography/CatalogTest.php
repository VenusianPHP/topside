<?php

declare(strict_types=1);

require_once __DIR__.'/Support/typography.php';
require_once __DIR__.'/Support/fonts.php';

use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;

function makeCatalog(string $driver, array $files): FontCatalog
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    topside(['typography' => ['catalog' => $driver, 'files' => $files]]);

    return app('typography.catalogs')->driver($driver)->catalog();
}

function buildCatalogFace(
    string $family,
    int $weight,
    int $fsSelection,
    array $cmapSegments,
    ?array $fvarAxes = null,
    ?string $typoFamily = null,
    int $macStyle = 0,
): array {
    $gl = otGlyfLoca(['', otBoxGlyph(0, 0, 500, 500)]);
    $names = [1 => $family];
    if (! is_null($typoFamily)) {
        $names[16] = $typoFamily;
    }
    $tables = [
        'head' => otHead(1000, 0, $macStyle),
        'maxp' => otMaxp(2),
        'hhea' => otHhea(800, -200, 0),
        'OS/2' => otOs2($weight, $fsSelection),
        'name' => otName($names),
        'cmap' => otCmap4($cmapSegments),
        'glyf' => $gl['glyf'],
        'loca' => $gl['loca'],
    ];
    if (! is_null($fvarAxes)) {
        $tables['fvar'] = otFvar($fvarAxes);
    }

    return $tables;
}

/** A 'name' table of the records [platform, encoding, language, name ID, bytes] as they stand. */
function catName(array $records): string
{
    $headerSize = 6 + count($records) * 12;
    $recs = '';
    $strings = '';
    foreach ($records as [$platform, $encoding, $language, $id, $bytes]) {
        $recs .= otU16($platform).otU16($encoding).otU16($language).otU16($id).otU16(strlen($bytes)).otU16(strlen($strings));
        $strings .= $bytes;
    }

    return otU16(0).otU16(count($records)).otU16($headerSize).$recs.$strings;
}

/** A format 4 'cmap' of the segments [start, end, idDelta, idRangeOffset] as they stand, ended by 0xFFFF. */
function catCmap4Raw(array $segments, string $glyphIds = ''): string
{
    $segments[] = [0xFFFF, 0xFFFF, 1, 0];
    $count = count($segments);
    $ends = $starts = $deltas = $ranges = '';
    foreach ($segments as [$start, $end, $delta, $rangeOffset]) {
        $ends .= otU16($end);
        $starts .= otU16($start);
        $deltas .= otU16($delta);
        $ranges .= otU16($rangeOffset);
    }
    $sub = otU16(4).otU16(16 + $count * 8 + strlen($glyphIds)).otU16(0).otU16($count * 2).otU16(2).otU16(0).otU16(0)
        .$ends.otU16(0).$starts.$deltas.$ranges.$glyphIds;

    return otU16(0).otU16(1).otU16(3).otU16(1).otU32(12).$sub;
}

/**
 * One face's tables: 'head' of 1000 units per em, 'OS/2' of weight 400, the family as a Windows record, A to Z mapped,
 * and 'glyf' and 'loca'; $tables replaces or adds tables, a null one taken away.
 *
 * @param array<string, ?string> $tables
 * @return array<string, string>
 */
function catFace(string $family, array $tables = []): array
{
    $gl = otGlyfLoca(['', otBoxGlyph(0, 0, 500, 500)]);

    return array_filter([
        'head' => otHead(1000),
        'maxp' => otMaxp(2),
        'hhea' => otHhea(800, -200, 0),
        'OS/2' => otOs2(400, 0),
        'name' => otName([1 => $family]),
        'cmap' => otCmap4([[0x41, 0x5A, 1]]),
        'glyf' => $gl['glyf'],
        'loca' => $gl['loca'],
        ...$tables,
    ], static fn (?string $bytes): bool => ! is_null($bytes));
}

/** A face of 'A' alone at one strike of $ppem pixels per em, in the family at the weight, with no outlines. */
function catStrikeFace(string $family, int $weight, int $ppem): array
{
    $strike = otSbitTables([otSbitStrike($ppem, 1, [otSbitSubtable(1, 1, 1, 1, [1 => otSmallMetrics(1, 1, 0, 1, 1)."\x80"])])]);

    return catFace($family, ['glyf' => null, 'loca' => null, 'OS/2' => otOs2($weight, 0), 'cmap' => otCmap4([[0x41, 0x41, 1]])] + $strike);
}

/** A directory of its own under the temporary directory, removed with everything in it when the test ends. */
function catDirectory(): string
{
    $dir = sys_get_temp_dir().'/topside-cat-'.bin2hex(random_bytes(6));
    mkdir($dir, 0777, true);
    register_shutdown_function(static function () use ($dir): void {
        exec('chmod -R u+rwx '.escapeshellarg($dir).' && rm -rf '.escapeshellarg($dir));
    });

    return $dir;
}

/** The refusal a call throws, as its message. */
function catRefusal(Closure $call): string
{
    try {
        $call();
    } catch (TypographyException $refusal) {
        return $refusal->getMessage();
    }

    return 'no refusal';
}

describe('the c and php catalog drivers', function (): void {
    it('matches by family order, nearest weight, then slant, including variable wght clamping', function (string $driver): void {
        $dir = sys_get_temp_dir().'/topside-cat-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $regular = $dir.'/01-sans-regular.ttf';
        $bold = $dir.'/02-sans-bold.ttf';
        $italic = $dir.'/03-sans-italic.ttf';
        $oblique = $dir.'/04-sans-oblique.ttf';
        $var = $dir.'/05-flex.ttf';
        $ttc = $dir.'/06-pack.ttc';
        file_put_contents($dir.'/README.txt', 'ignored non-font file');

        file_put_contents($regular, otSfnt(buildCatalogFace('Sans', 400, 0, [[0x41, 0x5A, 1]])));
        file_put_contents($bold, otSfnt(buildCatalogFace('Sans', 700, 0, [[0x41, 0x5A, 1]])));
        file_put_contents($italic, otSfnt(buildCatalogFace('Sans', 400, 0x0001, [[0x41, 0x5A, 1]])));
        file_put_contents($oblique, otSfnt(buildCatalogFace('Sans', 700, 0x0201, [[0x41, 0x5A, 1]])));
        file_put_contents($var, otSfnt(buildCatalogFace('Flex', 400, 0, [[0x41, 0x5A, 1]], [['wght', 200.0, 400.0, 800.0]])));
        file_put_contents($ttc, otCollection([
            buildCatalogFace('Pack Legacy', 400, 0, [[0x30, 0x39, 1]], null, 'Pack'),
            buildCatalogFace('Pack Legacy', 600, 0, [[0x30, 0x39, 1], [0x6F22, 0x6F22, 1]], null, 'Pack', 0x0002),
        ]));

        try {
            $catalog = makeCatalog($driver, [$dir]);

            // First family found wins, case-insensitively
            expect($catalog->match(new FontRequest(['Missing', 'sans'], 400, FontSlant::UPRIGHT), 16.0))
                ->toEqual(new FontSource($regular, 0));

            // Nearest weight then slant
            expect($catalog->match(new FontRequest(['Sans'], 650, FontSlant::UPRIGHT), 16.0))
                ->toEqual(new FontSource($bold, 0));
            expect($catalog->match(new FontRequest(['Sans'], 400, FontSlant::ITALIC), 16.0))
                ->toEqual(new FontSource($italic, 0));
            expect($catalog->match(new FontRequest(['Sans'], 700, FontSlant::OBLIQUE), 16.0))
                ->toEqual(new FontSource($oblique, 0));

            // Variable wght axis clamped into [200, 800]
            expect($catalog->match(new FontRequest(['Flex'], 550), 16.0))
                ->toEqual(new FontSource($var, 0, ['wght' => 550.0]));
            expect($catalog->match(new FontRequest(['Flex'], 950), 16.0))
                ->toEqual(new FontSource($var, 0, ['wght' => 800.0]));

            // Collection + typographic family ID 16 + macStyle italic fallback
            expect($catalog->match(new FontRequest(['Pack'], 600, FontSlant::ITALIC), 16.0))
                ->toEqual(new FontSource($ttc, 1));

            // covering() walks request order with $skip
            $req = new FontRequest(['Sans'], 400, FontSlant::UPRIGHT);
            expect($catalog->covering($req, 16.0, ord('A'), 0))->toEqual(new FontSource($regular, 0))
                ->and($catalog->covering($req, 16.0, ord('A'), 1))->toEqual(new FontSource($italic, 0))
                ->and($catalog->covering($req, 16.0, ord('A'), 2))->toEqual(new FontSource($bold, 0))
                ->and($catalog->covering($req, 16.0, 0x6F22, 0))->toEqual(new FontSource($ttc, 1))
                ->and($catalog->covering($req, 16.0, 0x6F22, 1))->toBeNull()
                ->and($catalog->covering($req, 16.0, 0x1F600, 0))->toBeNull();

            // describe() on indexed faces and on a face outside typography.files
            expect($catalog->describe(new FontSource($oblique, 0)))
                ->toEqual(new FontRequest(['Sans'], 700, FontSlant::OBLIQUE));
            expect($catalog->describe(new FontSource($ttc, 1)))
                ->toEqual(new FontRequest(['Pack'], 600, FontSlant::ITALIC));

            $outside = otWriteTempFont(otSfnt(buildCatalogFace('Outside', 300, 0x0001, [[0x41, 0x41, 1]])));
            try {
                expect($catalog->describe(new FontSource($outside, 0)))
                    ->toEqual(new FontRequest(['Outside'], 300, FontSlant::ITALIC));
            } finally {
                @unlink($outside);
            }

            // Missing family throws listing available families
            expect(fn () => $catalog->match(new FontRequest(['Unknown']), 16.0))
                ->toThrow(TypographyException::class, 'Flex, Pack, Sans');
        } finally {
            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }
    })->with(['c', 'php']);

    it('covers format 12 supplementary code points by its groups', function (string $driver): void {
        // One group, 0x1F600..0x1F605 from glyph 1: those six code points, and none on either side.
        $emoji = otWriteTempFont(otSfnt(catFace('Symbols', ['cmap' => otCmap12([[0x1F600, 0x1F605, 1]])])));

        try {
            $catalog = makeCatalog($driver, [$emoji]);
            $req = new FontRequest(['Symbols']);

            expect($catalog->match($req, 16.0))->toEqual(new FontSource($emoji, 0))
                ->and($catalog->covering($req, 16.0, 0x1F600))->toEqual(new FontSource($emoji, 0))
                ->and($catalog->covering($req, 16.0, 0x1F603))->toEqual(new FontSource($emoji, 0))
                ->and($catalog->covering($req, 16.0, 0x1F605))->toEqual(new FontSource($emoji, 0))
                ->and($catalog->covering($req, 16.0, 0x1F5FF))->toBeNull()
                ->and($catalog->covering($req, 16.0, 0x1F606))->toBeNull()
                ->and($catalog->covering($req, 16.0, 0x41))->toBeNull()
                ->and($catalog->describe(new FontSource($emoji, 0)))->toEqual(new FontRequest(['Symbols'], 400, FontSlant::UPRIGHT));
        } finally {
            @unlink($emoji);
        }
    })->with(['c', 'php']);

    it('joins format 12 ranges in 64 bits, so a group through 0xFFFFFFFF wraps round to no other', function (string $driver): void {
        // Wide: 5..0xFFFFFFFF, then 10..20, both to glyph 1: one range from 5 on, which holds 0x19. Whole: one code
        // point, 0xFFFFFFFF, to glyph 0, which covers nothing.
        $dir = catDirectory();
        file_put_contents($dir.'/a.ttf', otSfnt(catFace('Wide', ['cmap' => otCmap12([[5, 0xFFFFFFFF, 1], [10, 20, 1]])])));
        file_put_contents($dir.'/b.ttf', otSfnt(catFace('Whole', ['cmap' => otCmap12([[0xFFFFFFFF, 0xFFFFFFFF, 0]])])));
        $catalog = makeCatalog($driver, [$dir]);
        $wide = new FontRequest(['Wide']);

        expect($catalog->covering($wide, 16.0, 4))->toBeNull()
            ->and($catalog->covering($wide, 16.0, 7))->toEqual(new FontSource($dir.'/a.ttf', 0))
            ->and($catalog->covering($wide, 16.0, 0x19))->toEqual(new FontSource($dir.'/a.ttf', 0))
            ->and($catalog->covering($wide, 16.0, 0x19, 1))->toBeNull()
            ->and($catalog->covering(new FontRequest(['Whole']), 16.0, 0))->toBeNull()
            ->and($catalog->covering(new FontRequest(['Whole']), 16.0, 0x10FFFF))->toEqual(new FontSource($dir.'/a.ttf', 0));
    })->with(['c', 'php']);

    it('covers a code point of a format 4 cmap only where the format 4 lookup maps it', function (string $driver): void {
        // Segment 0 is 0x41..0x41 to glyph 1, segment 1 0x30..0x5A to glyph 2. The lookup takes the first segment whose
        // end is at or past the code point: for 0x42 segment 1, which holds it; for 0x30 segment 0, which does not.
        // Segment 2 maps 0x60..0x62 through idRangeOffset 4, from its own place in the array to the 3 glyph ids after
        // it, 0, 1 and 0: 0x61 only. The last segment, 0xFFFF with idDelta 1, maps 0xFFFF to glyph 0.
        $cmap = catCmap4Raw([[0x41, 0x41, 1 - 0x41, 0], [0x30, 0x5A, 2 - 0x30, 0], [0x60, 0x62, 0, 4]], otU16(0).otU16(1).otU16(0));
        $font = otWriteTempFont(otSfnt(catFace('Alpha', ['cmap' => $cmap])));

        try {
            $catalog = makeCatalog($driver, [$font]);
            $req = new FontRequest(['Alpha']);

            expect($catalog->covering($req, 16.0, 0x41))->toEqual(new FontSource($font, 0))
                ->and($catalog->covering($req, 16.0, 0x42))->toEqual(new FontSource($font, 0))
                ->and($catalog->covering($req, 16.0, 0x5A))->toEqual(new FontSource($font, 0))
                ->and($catalog->covering($req, 16.0, 0x30))->toBeNull()
                ->and($catalog->covering($req, 16.0, 0x40))->toBeNull()
                ->and($catalog->covering($req, 16.0, 0x5B))->toBeNull()
                ->and($catalog->covering($req, 16.0, 0x60))->toBeNull()
                ->and($catalog->covering($req, 16.0, 0x61))->toEqual(new FontSource($font, 0))
                ->and($catalog->covering($req, 16.0, 0x62))->toBeNull()
                ->and($catalog->covering($req, 16.0, 0xFFFF))->toBeNull();
        } finally {
            @unlink($font);
        }
    })->with(['c', 'php']);

    it('passes over a face with none of the glyph tables a face reads', function (string $driver): void {
        // a.ttf has glyf and loca, c.otf 'CFF ' alone, d.otf 'CFF2' alone and f.otb a strike in 'EBLC' with 'EBDT':
        // kept. b.ttf has none, e.ttf glyf without loca, g.otb 'EBLC' without a data table, h.otb 'EBLC' and 'EBDT'
        // beside 'CBLC', whose glyphs are color bitmaps, and i.otb 'EBLC' and 'EBDT' holding no strike: passed over,
        // as the face would refuse each.
        $dir = catDirectory();
        $none = ['glyf' => null, 'loca' => null];
        $strike = otSbitTables([otSbitStrike(10, 1, [otSbitSubtable(1, 1, 1, 1, [1 => otSmallMetrics(1, 1, 0, 1, 1)."\x80"])])]);
        file_put_contents($dir.'/a.ttf', otSfnt(catFace('Alpha')));
        file_put_contents($dir.'/b.ttf', otSfnt(catFace('Beta', $none)));
        file_put_contents($dir.'/c.otf', otSfnt(catFace('Gamma', $none + ['CFF ' => otU32(0)]), 0x4F54544F));
        file_put_contents($dir.'/d.otf', otSfnt(catFace('Delta', $none + ['CFF2' => otU32(0)]), 0x4F54544F));
        file_put_contents($dir.'/e.ttf', otSfnt(catFace('Epsilon', ['loca' => null])));
        file_put_contents($dir.'/f.otb', otSfnt(catFace('Zeta', $none + $strike)));
        file_put_contents($dir.'/g.otb', otSfnt(catFace('Eta', $none + ['EBLC' => $strike['EBLC']])));
        file_put_contents($dir.'/h.otb', otSfnt(catFace('Theta', $none + $strike + ['CBLC' => $strike['EBLC']])));
        file_put_contents($dir.'/i.otb', otSfnt(catFace('Iota', $none + ['EBLC' => otU32(0x00020000).otU32(0), 'EBDT' => otU32(0x00020000)])));
        $catalog = makeCatalog($driver, [$dir]);

        expect(catRefusal(fn () => $catalog->match(new FontRequest(['Beta', 'Epsilon', 'Eta', 'Theta', 'Iota']), 16.0)))
            ->toBe('The catalog has no face of Beta, Epsilon, Eta, Theta, Iota; the families it has are Alpha, Delta, Gamma, Zeta.')
            ->and($catalog->match(new FontRequest(['Zeta']), 16.0))->toEqual(new FontSource($dir.'/f.otb', 0))
            ->and($catalog->covering(new FontRequest(['Beta']), 16.0, 0x41, 4))->toBeNull();
    })->with(['c', 'php']);

    it('answers a family written as a file a size with the file of the size asked for, whichever was added first', function (string $driver): void {
        $dir = catDirectory();
        file_put_contents($dir.'/ten.otb', otSfnt(catStrikeFace('Cells', 400, 10)));
        file_put_contents($dir.'/twelve.otb', otSfnt(catStrikeFace('Cells', 400, 12)));
        $req = new FontRequest(['Cells']);

        foreach ([[$dir.'/ten.otb', $dir.'/twelve.otb'], [$dir.'/twelve.otb', $dir.'/ten.otb']] as $files) {
            $catalog = makeCatalog($driver, $files);
            // 13 is 1 from 12 and 3 from 10; 9 is 1 from 10 and 3 from 12.
            expect($catalog->match($req, 12.0)->path)->toBe($dir.'/twelve.otb')
                ->and($catalog->match($req, 10.0)->path)->toBe($dir.'/ten.otb')
                ->and($catalog->match($req, 13.0)->path)->toBe($dir.'/twelve.otb')
                ->and($catalog->match($req, 9.0)->path)->toBe($dir.'/ten.otb')
                ->and($catalog->covering($req, 10.0, 0x41, 0)?->path)->toBe($dir.'/ten.otb')
                ->and($catalog->covering($req, 10.0, 0x41, 1)?->path)->toBe($dir.'/twelve.otb')
                ->and($catalog->covering($req, 12.0, 0x41, 0)?->path)->toBe($dir.'/twelve.otb')
                ->and($catalog->covering($req, 12.0, 0x41, 2))->toBeNull();
        }
    })->with(['c', 'php']);

    it('ranks a face by its size before its weight, and a face that scales as having every size', function (string $driver): void {
        $dir = catDirectory();
        file_put_contents($dir.'/regular10.otb', otSfnt(catStrikeFace('Cells', 400, 10)));
        file_put_contents($dir.'/bold12.otb', otSfnt(catStrikeFace('Cells', 700, 12)));
        file_put_contents($dir.'/outlines.ttf', otSfnt(catFace('Cells')));
        $req = new FontRequest(['Cells']);

        // The heavier face at 12 is 0 from the size and 300 from the weight; the face of the weight asked for is 2 from it.
        $catalog = makeCatalog($driver, [$dir.'/regular10.otb', $dir.'/bold12.otb']);
        expect($catalog->match($req, 12.0)->path)->toBe($dir.'/bold12.otb')
            ->and($catalog->covering($req, 12.0, 0x41, 0)?->path)->toBe($dir.'/bold12.otb');

        $catalog = makeCatalog($driver, [$dir.'/regular10.otb', $dir.'/bold12.otb', $dir.'/outlines.ttf']);
        expect($catalog->match($req, 11.0)->path)->toBe($dir.'/outlines.ttf')
            ->and($catalog->match($req, 10.0)->path)->toBe($dir.'/regular10.otb')
            ->and(array_map(fn (int $skip): ?string => $catalog->covering($req, 11.0, 0x41, $skip)?->path, [0, 1, 2, 3]))
            ->toBe([$dir.'/outlines.ttf', $dir.'/regular10.otb', $dir.'/bold12.otb', null]);
    })->with(['c', 'php']);

    it('refuses a size that is not finite and above 0', function (string $driver, float $size): void {
        $dir = catDirectory();
        file_put_contents($dir.'/a.ttf', otSfnt(catFace('Alpha')));
        $catalog = makeCatalog($driver, [$dir]);
        $req = new FontRequest(['Alpha']);

        expect(fn () => $catalog->match($req, $size))->toThrow(TypographyException::class)
            ->and(fn () => $catalog->covering($req, $size, 0x41))->toThrow(TypographyException::class);
    })->with(['c', 'php'])->with([0.0, -1.0, NAN, INF, -INF]);

    it('refuses a collection whose bytes cannot hold the faces it says it has, and passes it over in a directory', function (string $driver): void {
        // 'ttcf', version 1.0, then a count. 64 bytes hold at most 64 / 32 = 2 faces; 0 faces is refused too.
        $dir = catDirectory();
        file_put_contents($dir.'/huge.ttc', str_pad('ttcf'.otU32(0x00010000).otU32(0xFFFFFFFF), 64, "\0"));
        file_put_contents($dir.'/none.ttc', str_pad('ttcf'.otU32(0x00010000).otU32(0), 64, "\0"));
        file_put_contents($dir.'/three.ttc', str_pad('ttcf'.otU32(0x00010000).otU32(3), 64, "\0"));
        file_put_contents($dir.'/a.ttf', otSfnt(catFace('Alpha')));

        expect(catRefusal(fn () => makeCatalog($driver, [$dir.'/huge.ttc'])))
            ->toBe('The collection says it has 4294967295 faces, which its 64 bytes cannot hold.')
            ->and(catRefusal(fn () => makeCatalog($driver, [$dir.'/none.ttc'])))
            ->toBe('The collection says it has 0 faces, which its 64 bytes cannot hold.')
            ->and(catRefusal(fn () => makeCatalog($driver, [$dir.'/three.ttc'])))
            ->toBe('The collection says it has 3 faces, which its 64 bytes cannot hold.')
            ->and(catRefusal(fn () => makeCatalog($driver, [$dir])->match(new FontRequest(['Missing']), 16.0)))
            ->toBe('The catalog has no face of Missing; the families it has are Alpha.');
    })->with(['c', 'php']);

    it('refuses in describe() a face whose units per em lie outside 16 to 16384', function (string $driver): void {
        // None of the three is in typography.files, so describe() reads each: 16 is the least kept, 15 and 16385 are
        // refused as the 'head' reader refuses them.
        $catalog = makeCatalog($driver, []);
        $low = otWriteTempFont(otSfnt(catFace('Low', ['head' => otHead(15)])));
        $least = otWriteTempFont(otSfnt(catFace('Least', ['head' => otHead(16)])));
        $high = otWriteTempFont(otSfnt(catFace('High', ['head' => otHead(16385)])));

        try {
            expect(catRefusal(fn () => $catalog->describe(new FontSource($low, 0))))
                ->toBe("Cannot describe {$low}#0: The 'head' table's units per em, 15, lies outside 16 to 16384.")
                ->and(catRefusal(fn () => $catalog->describe(new FontSource($high, 0))))
                ->toBe("Cannot describe {$high}#0: The 'head' table's units per em, 16385, lies outside 16 to 16384.")
                ->and($catalog->describe(new FontSource($least, 0)))->toEqual(new FontRequest(['Least'], 400, FontSlant::UPRIGHT));
        } finally {
            array_map('unlink', [$low, $least, $high]);
        }
    })->with(['c', 'php']);

    it('enters a directory once, however many links lead back to it', function (string $driver): void {
        // dir holds a.ttf and two links to itself. Walked, dir is entered once: one face, and no second one to skip to.
        $dir = catDirectory();
        file_put_contents($dir.'/a.ttf', otSfnt(catFace('Alpha')));
        symlink($dir, $dir.'/loop');
        symlink($dir, $dir.'/also');
        $catalog = makeCatalog($driver, [$dir]);
        $req = new FontRequest(['Alpha']);

        expect($catalog->covering($req, 16.0, 0x41, 0))->toEqual(new FontSource($dir.'/a.ttf', 0))
            ->and($catalog->covering($req, 16.0, 0x41, 1))->toBeNull();
    })->with(['c', 'php']);

    it('walks a directory by name in byte order, passing over a file it cannot read or that is no font', function (string $driver): void {
        // In strcmp order: 'B.ttf' (0x42), 'Sub' (0x53), 'Sub/x.ttf', 'a.ttf' (0x61), 'c.ttf', 'locked.ttf' (no read
        // permission), 'note.txt' (no font). The four faces tie on everything, so covering() answers them in that
        // order; the locked file and the note are passed over.
        $dir = catDirectory();
        mkdir($dir.'/Sub');
        foreach (['B.ttf', 'Sub/x.ttf', 'a.ttf', 'c.ttf', 'locked.ttf'] as $name) {
            file_put_contents($dir.'/'.$name, otSfnt(catFace('Alpha')));
        }
        file_put_contents($dir.'/note.txt', 'not a font');
        chmod($dir.'/locked.ttf', 0);
        $catalog = makeCatalog($driver, [$dir]);
        $req = new FontRequest(['Alpha']);

        expect(array_map(fn (int $skip): ?string => $catalog->covering($req, 16.0, 0x41, $skip)?->path, [0, 1, 2, 3, 4]))
            ->toBe([$dir.'/B.ttf', $dir.'/Sub/x.ttf', $dir.'/a.ttf', $dir.'/c.ttf', null]);
    })->with(['c', 'php']);

    it('names what it refuses: a path it cannot open, a file given that is no font, a directory it cannot open', function (string $driver): void {
        $dir = catDirectory();
        file_put_contents($dir.'/note.txt', 'not a font');
        mkdir($dir.'/shut');
        mkdir($dir.'/walk');
        mkdir($dir.'/walk/shut');
        chmod($dir.'/walk/shut', 0);

        expect(catRefusal(fn () => makeCatalog($driver, [$dir.'/missing.ttf'])))
            ->toBe("The file {$dir}/missing.ttf could not be opened.")
            ->and(catRefusal(fn () => makeCatalog($driver, [$dir.'/note.txt'])))
            ->toBe("'{$dir}/note.txt' is not an OpenType font or collection.")
            ->and(catRefusal(fn () => makeCatalog($driver, [$dir.'/walk'])))
            ->toBe("The directory {$dir}/walk/shut could not be opened.")
            ->and(catRefusal(fn () => makeCatalog($driver, [$dir.'/shut'])->describe(new FontSource($dir.'/missing.ttf', 0))))
            ->toBe("Cannot describe {$dir}/missing.ttf#0: The file {$dir}/missing.ttf could not be opened.");
    })->with(['c', 'php']);

    it('keeps the family from name ID 16, else 1, of the platform it reads first, MacRoman decoded', function (string $driver): void {
        // a: ID 1 in MacRoman, Unicode and Windows: Windows wins. b: ID 16 in MacRoman ('Caf' 0x8E, 0x8E being U+00E9)
        // over ID 1 in Windows. c: ID 1 in MacRoman and Unicode: Unicode wins. d: a surrogate pair, U+1F600.
        $dir = catDirectory();
        $utf16 = static fn (string $text): string => mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');
        file_put_contents($dir.'/a.ttf', otSfnt(catFace('', ['name' => catName([
            [1, 0, 0, 1, 'Mac'], [0, 3, 0, 1, $utf16('Uni')], [3, 1, 0x0409, 1, $utf16('Win')],
        ])])));
        file_put_contents($dir.'/b.ttf', otSfnt(catFace('', ['name' => catName([
            [3, 1, 0x0409, 1, $utf16('Legacy')], [1, 0, 0, 16, "Caf\x8E"],
        ])])));
        file_put_contents($dir.'/c.ttf', otSfnt(catFace('', ['name' => catName([
            [1, 0, 0, 1, 'Mac'], [0, 3, 0, 1, $utf16('Uni')],
        ])])));
        file_put_contents($dir.'/d.ttf', otSfnt(catFace('', ['name' => catName([
            [3, 1, 0x0409, 1, otU16(0x41).otU16(0xD83D).otU16(0xDE00)],
        ])])));
        $catalog = makeCatalog($driver, [$dir]);

        expect(catRefusal(fn () => $catalog->match(new FontRequest(['Missing']), 16.0)))
            ->toBe("The catalog has no face of Missing; the families it has are A\u{1F600}, Caf\u{E9}, Uni, Win.")
            ->and($catalog->describe(new FontSource($dir.'/b.ttf', 0)))->toEqual(new FontRequest(["Caf\u{E9}"], 400, FontSlant::UPRIGHT))
            ->and($catalog->match(new FontRequest(["CAF\u{E9}"]), 16.0))->toEqual(new FontSource($dir.'/b.ttf', 0))
            ->and(catRefusal(fn () => $catalog->match(new FontRequest(["CAF\u{C9}"]), 16.0)))
            ->toBe("The catalog has no face of CAF\u{C9}; the families it has are A\u{1F600}, Caf\u{E9}, Uni, Win.");
    })->with(['c', 'php']);

    it('keeps weight 1 to 1000 or 400, and the slant from fsSelection bits 9 and 0, then macStyle bit 1', function (string $driver): void {
        // a: weight 0 is 400. b: 1500 is 1000. c: no OS/2: 400, upright. d: fsSelection 0x0201: oblique. e: 0x0001:
        // italic. f: macStyle 2 alone: italic. g: an OS/2 of version 1 in 78 bytes, short of its 86, is not read:
        // weight 700 and fsSelection 0x0200 are not kept, and macStyle 2 makes it italic.
        $dir = catDirectory();
        $os2v1 = otU16(1).substr(otOs2(700, 0x0200), 2);
        $faces = [
            'a' => ['OS/2' => otOs2(0, 0)],
            'b' => ['OS/2' => otOs2(1500, 0)],
            'c' => ['OS/2' => null],
            'd' => ['OS/2' => otOs2(500, 0x0201)],
            'e' => ['OS/2' => otOs2(500, 0x0001)],
            'f' => ['OS/2' => otOs2(500, 0), 'head' => otHead(1000, 0, 2)],
            'g' => ['OS/2' => $os2v1, 'head' => otHead(1000, 0, 2)],
        ];
        foreach ($faces as $name => $tables) {
            file_put_contents("{$dir}/{$name}.ttf", otSfnt(catFace(strtoupper($name), $tables)));
        }
        $catalog = makeCatalog($driver, [$dir]);
        $described = array_map(
            fn (string $name): array => (fn (FontRequest $r): array => [$r->weight, $r->slant])($catalog->describe(new FontSource("{$dir}/{$name}.ttf", 0))),
            array_keys($faces),
        );

        expect($described)->toBe([
            [400, FontSlant::UPRIGHT],
            [1000, FontSlant::UPRIGHT],
            [400, FontSlant::UPRIGHT],
            [500, FontSlant::OBLIQUE],
            [500, FontSlant::ITALIC],
            [500, FontSlant::ITALIC],
            [400, FontSlant::ITALIC],
        ]);
    })->with(['c', 'php']);

    it('places the wght axis alone, in IEEE double, and orders match() and covering() as the C orders them', function (string $driver): void {
        // Alpha: a.ttf weight 101 upright; b.ttf weight 300 with a wdth axis alone, which is not kept; c.ttf weight 400
        // with wdth, then wght from 100.5 to 600; d.ttf 101 italic; e.ttf 101 upright. alpha, the same family by ASCII
        // case and another by bytes: f.ttf 99. Beta: g.ttf 100.
        // match(['ALPHA'], 100): c lies 0.5 off, at 100.5; a, d, e and f 1, b 200. At 101 italic a, c, d and e lie 0
        // off and d alone is italic. At 101 upright a is the first indexed of a, c and e.
        $dir = catDirectory();
        file_put_contents($dir.'/a.ttf', otSfnt(catFace('Alpha', ['OS/2' => otOs2(101, 0)])));
        file_put_contents($dir.'/b.ttf', otSfnt(catFace('Alpha', ['OS/2' => otOs2(300, 0), 'fvar' => otFvar([['wdth', 50.0, 100.0, 200.0]])])));
        file_put_contents($dir.'/c.ttf', otSfnt(catFace('Alpha', ['fvar' => otFvar([['wdth', 50.0, 100.0, 200.0], ['wght', 100.5, 400.0, 600.0]])])));
        file_put_contents($dir.'/d.ttf', otSfnt(catFace('Alpha', ['OS/2' => otOs2(101, 0x0001)])));
        file_put_contents($dir.'/e.ttf', otSfnt(catFace('Alpha', ['OS/2' => otOs2(101, 0)])));
        file_put_contents($dir.'/f.ttf', otSfnt(catFace('alpha', ['OS/2' => otOs2(99, 0)])));
        file_put_contents($dir.'/g.ttf', otSfnt(catFace('Beta', ['OS/2' => otOs2(100, 0)])));
        $catalog = makeCatalog($driver, [$dir]);
        $paths = fn (FontRequest $req): array => array_map(
            fn (int $skip): ?array => ($hit = $catalog->covering($req, 16.0, 0x41, $skip)) ? [basename($hit->path), $hit->variations] : null,
            range(0, 7),
        );

        expect($catalog->match(new FontRequest(['ALPHA'], 100), 16.0))->toEqual(new FontSource($dir.'/c.ttf', 0, ['wght' => 100.5]))
            ->and($catalog->match(new FontRequest(['ALPHA'], 101, FontSlant::ITALIC), 16.0))->toEqual(new FontSource($dir.'/d.ttf', 0))
            ->and($catalog->match(new FontRequest(['ALPHA'], 101), 16.0))->toEqual(new FontSource($dir.'/a.ttf', 0))
            ->and($catalog->match(new FontRequest(['Gamma', 'beta'], 1000), 16.0))->toEqual(new FontSource($dir.'/g.ttf', 0))
            // covering() at 650: Beta's g first, then Alpha's by weight distance: c 50 (at its 600), b 350, a d e 549,
            // f 551; a and e upright before d italic, a before e by the order indexed.
            ->and($paths(new FontRequest(['Beta', 'Alpha'], 650)))->toBe([
                ['g.ttf', []], ['c.ttf', ['wght' => 600.0]], ['b.ttf', []], ['a.ttf', []], ['e.ttf', []],
                ['d.ttf', []], ['f.ttf', []], null,
            ])
            // No family asked for is in the catalog, so all rank alike, by weight distance from 100: g 0, c 0.5, a d e
            // f 1 (d italic last of them), b 200.
            ->and($paths(new FontRequest(['Gamma'], 100)))->toBe([
                ['g.ttf', []], ['c.ttf', ['wght' => 100.5]], ['a.ttf', []], ['e.ttf', []], ['f.ttf', []], ['d.ttf', []],
                ['b.ttf', []], null,
            ]);
    })->with(['c', 'php']);
});
