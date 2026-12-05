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
            expect($catalog->match(new FontRequest(['Missing', 'sans'], 400, FontSlant::UPRIGHT)))
                ->toEqual(new FontSource($regular, 0));

            // Nearest weight then slant
            expect($catalog->match(new FontRequest(['Sans'], 650, FontSlant::UPRIGHT)))
                ->toEqual(new FontSource($bold, 0));
            expect($catalog->match(new FontRequest(['Sans'], 400, FontSlant::ITALIC)))
                ->toEqual(new FontSource($italic, 0));
            expect($catalog->match(new FontRequest(['Sans'], 700, FontSlant::OBLIQUE)))
                ->toEqual(new FontSource($oblique, 0));

            // Variable wght axis clamped into [200, 800]
            expect($catalog->match(new FontRequest(['Flex'], 550)))
                ->toEqual(new FontSource($var, 0, ['wght' => 550.0]));
            expect($catalog->match(new FontRequest(['Flex'], 950)))
                ->toEqual(new FontSource($var, 0, ['wght' => 800.0]));

            // Collection + typographic family ID 16 + macStyle italic fallback
            expect($catalog->match(new FontRequest(['Pack'], 600, FontSlant::ITALIC)))
                ->toEqual(new FontSource($ttc, 1));

            // covering() walks request order with $skip
            $req = new FontRequest(['Sans'], 400, FontSlant::UPRIGHT);
            expect($catalog->covering($req, ord('A'), 0))->toEqual(new FontSource($regular, 0))
                ->and($catalog->covering($req, ord('A'), 1))->toEqual(new FontSource($italic, 0))
                ->and($catalog->covering($req, ord('A'), 2))->toEqual(new FontSource($bold, 0))
                ->and($catalog->covering($req, 0x6F22, 0))->toEqual(new FontSource($ttc, 1))
                ->and($catalog->covering($req, 0x6F22, 1))->toBeNull()
                ->and($catalog->covering($req, 0x1F600, 0))->toBeNull();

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
            expect(fn () => $catalog->match(new FontRequest(['Unknown'])))
                ->toThrow(TypographyException::class, 'Flex, Pack, Sans');
        } finally {
            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }
    })->with(['c', 'php']);

    it('gives identical answers from c and php catalogs across format 12 supplementary codepoints', function (): void {
        if (! extension_loaded('letters')) {
            test()->markTestSkipped('The letters extension is not loaded.');
        }

        $gl = otGlyfLoca(['', otBoxGlyph(0, 0, 500, 500)]);
        $emoji = otWriteTempFont(otSfnt([
            'head' => otHead(1000),
            'maxp' => otMaxp(2),
            'hhea' => otHhea(800, -200, 0),
            'OS/2' => otOs2(400, 0),
            'name' => otName([1 => 'Symbols']),
            'cmap' => otCmap12([[0x1F600, 0x1F605, 1]]),
            'glyf' => $gl['glyf'],
            'loca' => $gl['loca'],
        ]));

        try {
            $c = makeCatalog('c', [$emoji]);
            $p = makeCatalog('php', [$emoji]);
            $req = new FontRequest(['Symbols']);

            expect($p->match($req))->toEqual($c->match($req))
                ->and($p->covering($req, 0x1F603))->toEqual($c->covering($req, 0x1F603))
                ->and($p->covering($req, 0x1F603))->toEqual(new FontSource($emoji, 0))
                ->and($p->covering($req, 0x1F606))->toBeNull()
                ->and($p->describe(new FontSource($emoji, 0)))->toEqual($c->describe(new FontSource($emoji, 0)));
        } finally {
            @unlink($emoji);
        }
    });
});
