<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;
use Surface\Typography\Font;
use Surface\Typography\TextSetter;
use Surface\Typography\Typography;
use Venusian\Topside\Tests\Fakes\Typography\BlankFace;
use Venusian\Topside\Tests\Fakes\Typography\BlankFaceDriver;
use Venusian\Topside\Tests\Fakes\Typography\BlankShaperDriver;
use Venusian\Topside\Tests\Fakes\Typography\FakeCatalogDriver;
use Venusian\Topside\Tests\Fakes\Typography\FakeTypesetter;

/*
| Typography::set() over the drivers the managers give: the fake catalog, a shaper and a face that hold no memory, a
| typesetter that reads none and answers one line for a paragraph, and topside's own line breaker and text orderer.
| What set() asks of its drivers is checked here; paragraphs set over glyph memory are ParagraphTest's, and what the
| typesetter does with glyph memory is the typesetter's suite.
*/

/**
 * A core whose managers give the fakes, with $typesetter as the typesetter and $face as every face opened.
 *
 * @return array{BlankShaperDriver, BlankFaceDriver}
 */
function setterApp(FakeTypesetter $typesetter, ?BlankFace $face = null): array
{
    topside(['typography' => ['catalog' => 'fake', 'shaper' => 'blank', 'face' => 'blank', 'typesetter' => 'fake']]);
    $shapers = new BlankShaperDriver();
    $faces = new BlankFaceDriver($face);
    app('typography.catalogs')->extend('fake', fn () => new FakeCatalogDriver());
    app('typography.shapers')->extend('blank', fn () => $shapers);
    app('typography.faces')->extend('blank', fn () => $faces);
    app('typography.typesetters')->extend('fake', fn () => $typesetter);

    return [$shapers, $faces];
}

it('shapes the text with the face the catalog matches, left to right, in its script and the language given', function (): void {
    [$shapers, $faces] = setterApp(new FakeTypesetter());

    Typography::set('AV', new Font(new FontRequest(['Serif', 'Sans']), 16.0), 'en-US');

    expect($faces->opened)->toBe(['/fonts/sans.otf#0'])
        ->and($shapers->shaper->shaped)->toBe([['AV', 0, 2, '/fonts/sans.otf#0', 16.0, TextDirection::LEFT_TO_RIGHT, 'Latn', 'en-US']])
        ->and(app('typography.setter'))->toBe(app(TextSetter::class));
});

it('shapes with the font\'s own source when it names one, and in no known language by default', function (): void {
    [$shapers, $faces] = setterApp(new FakeTypesetter());

    Typography::set('AV', new Font(new FontRequest(['Sans']), 12.0, new FontSource('/fonts/own.otf', 3)));

    expect($faces->opened)->toBe(['/fonts/own.otf#3'])
        ->and($shapers->shaper->shaped[0][7])->toBe('und');
});

it('sets one line: a run for each stretch placed on the baseline, its width their advances, its height the line box', function (): void {
    $typesetter = new FakeTypesetter(advance: 37.5);
    setterApp($typesetter);

    $text = Typography::set('AV 漢', new Font(new FontRequest(['Sans']), 20.0));
    $line = $text->lines[0];

    // "AV " is Latin and 漢 is Han: two stretches, each advancing what the fake answers.
    expect($typesetter->placed)->toBe([[0, 3, '/fonts/sans.otf#0', 20.0, 0.0, 16.0], [3, 6, '/fonts/sans.otf#0', 20.0, 37.5, 16.0]])
        ->and(count($text->lines))->toBe(1)
        ->and([$line->top, $line->baseline, $line->height, $line->left, $line->width])->toBe([0.0, 16.0, 20.0, 0.0, 75.0])
        ->and([$text->width, $text->height])->toBe([75.0, 20.0])
        ->and($text->runs())->toBe($line->runs)
        ->and($line->runs[0]->size())->toBe(20.0);
});

it('asks the face once for each glyph the typesetter lacks, and keeps its outline', function (): void {
    $outline = new OutlineMemory(0, 0, 0, 4, 2, 0, 3, 1, 0, 2, 0, 2, 64000, FillRule::NON_ZERO, new stdClass());
    $face = new BlankFace(new FontSource('/fonts/sans.otf'), outline: $outline);
    $typesetter = new FakeTypesetter(lacking: [36, 57]);
    setterApp($typesetter, $face);

    Typography::set('AV', new Font(new FontRequest(['Sans']), 16.0));

    expect($face->asked)->toBe([36, 57])
        ->and($typesetter->kept)->toBe([[36, null], [57, null]]);
});

it('keeps the pixels at the font\'s size of a face with no outlines', function (): void {
    $mask = new GlyphMask(0, 8, 13, 8, 0, -11, MaskDepth::ONE_BYTE, 255, new stdClass());
    $face = new BlankFace(new FontSource('/fonts/sans.otf'), outlines: false, sizes: [13.0], mask: $mask);
    $typesetter = new FakeTypesetter(lacking: [5]);
    setterApp($typesetter, $face);

    Typography::set('A', new Font(new FontRequest(['Sans']), 13.0));

    expect($face->asked)->toBe([5])
        ->and($typesetter->kept)->toBe([[5, 13.0]]);
});

it('keeps nothing for a glyph the face answers none for', function (): void {
    $face = new BlankFace(new FontSource('/fonts/sans.otf'));
    $typesetter = new FakeTypesetter(lacking: [3]);
    setterApp($typesetter, $face);

    Typography::set(' ', new Font(new FontRequest(['Sans']), 16.0));

    expect($face->asked)->toBe([3])
        ->and($typesetter->kept)->toBe([]);
});

it('refuses text that is not UTF-8', function (): void {
    setterApp(new FakeTypesetter());

    expect(fn () => Typography::set("A\xFF", new Font(new FontRequest(['Sans']), 16.0)))
        ->toThrow(TypographyException::class, 'A text to set is UTF-8.');
});

it('refuses a size a face with fixed sizes lacks, naming the sizes it has', function (): void {
    setterApp(new FakeTypesetter(), new BlankFace(new FontSource('/fonts/sans.otf'), outlines: false, sizes: [8.0, 16.0]));

    expect(fn () => Typography::set('A', new Font(new FontRequest(['Sans']), 12.0)))
        ->toThrow(TypographyException::class, 'The face /fonts/sans.otf#0 has the sizes 8, 16, not 12.');
});
