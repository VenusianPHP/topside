<?php

declare(strict_types=1);

require_once __DIR__.'/Support/typography.php';
require_once __DIR__.'/Support/fonts.php';

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Faces\CFontFaceDriver;
use Surface\Typography\Font;
use Surface\Typography\Typography;

/*
| A glyph the c face cannot read, met where it is first read: by the face, and by the typesetter, which loads the
| c face's glyphs itself when a run is drawn or measured. Either refusal names the source, as every driver's does.
*/

/** A font whose glyph 1, for 'A', says it has one contour and holds 4 bytes of the 10 its header needs. */
function brokenGlyphFont(): string
{
    $gl = otGlyfLoca(['', otU16(1).otU16(0)]);

    return otSfnt([
        'head' => otHead(1000), 'maxp' => otMaxp(2), 'hhea' => otHhea(800, -200, 100, 2),
        'OS/2' => otOs2(400, 0x0080, 800, -200, 100, 800, 200),
        'hmtx' => otU16(500).otU16(0).otU16(600).otU16(0),
        'name' => otName([1 => 'Broken']),
        'cmap' => otCmap4([[ord('A'), ord('A'), 1]]),
        'glyf' => $gl['glyf'], 'loca' => $gl['loca'],
    ]);
}

it('names the source when the c face cannot read a glyph', function (): void {
    $path = otTempFile(brokenGlyphFont(), '.ttf');
    $face = (new CFontFaceDriver())->face(new FontSource($path));

    expect(fn () => $face->outline(1))->toThrow(TypographyException::class, "Cannot read {$path}#0: ");
})->skip(! extension_loaded('letters'), 'needs the letters extension for the c face');

it('names the source when the c typesetter loads a glyph it cannot read, to draw or measure a run', function (): void {
    $path = otTempFile(brokenGlyphFont(), '.ttf');
    topside(['typography' => ['files' => [$path]]]);
    $run = Typography::set('A', new Font(new FontRequest(['Broken']), 20.0), 'en-US')->runs()[0];

    expect(fn () => $run->outline(FillRule::NON_ZERO))->toThrow(TypographyException::class, "Cannot read {$path}#0: ")
        ->and(fn () => $run->mask(1.0, MaskDepth::ONE_BYTE))->toThrow(TypographyException::class, "Cannot read {$path}#0: ")
        ->and(fn () => $run->box())->toThrow(TypographyException::class, "Cannot read {$path}#0: ");
})->skip(! extension_loaded('letters'), 'needs the letters extension for the c drivers');
