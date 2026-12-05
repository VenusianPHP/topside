<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\Toolkits\Styling\TextAlignment;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Font;
use Surface\Typography\Typography;
use Venusian\Topside\Tests\Fakes\Typography\BlankFace;
use Venusian\Topside\Tests\Fakes\Typography\BlankFaceDriver;
use Venusian\Topside\Tests\Fakes\Typography\CharShaper;
use Venusian\Topside\Tests\Fakes\Typography\CharShaperDriver;
use Venusian\Topside\Tests\Fakes\Typography\FakeCatalog;
use Venusian\Topside\Tests\Fakes\Typography\FakeCatalogDriver;
use Venusian\Topside\Tests\Fakes\Typography\SpaceLineBreakerDriver;

/*
| Typography::set() over a paragraph, with the c and the php typesetter and text orderer: a shaper that writes one
| glyph for each character into memory, glyph 0 where its source lacks the character; a catalog of faces and the
| ranges each has; faces that hold no memory, with a line of their own; and the breaker that breaks after a space.
| Every number is worked by hand from those: a glyph of 'Sans' advances 10, of 'Han' 20, of 'Bits' 8.
*/

dataset('typesetters', ['php', 'c']);

/**
 * A core whose managers give these fakes, with topside's own typesetter, rasterizer and text orderer of $driver.
 *
 * @param array<string, array{FontSource, list<array{int, int}>, FontRequest}> $catalog the catalog's faces, by family
 * @param array<string, BlankFace> $faces by source key
 * @param list<string> $ligatures
 */
function paragraphApp(string $driver, array $catalog = [], array $faces = [], array $ligatures = [], int $kept = 512): CharShaper
{
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    topside(['typography' => [
        'catalog' => 'fake', 'shaper' => 'chars', 'face' => 'blank', 'breaker' => 'space',
        'typesetter' => $driver, 'rasterizer' => $driver, 'orderer' => $driver, 'kept' => $kept,
    ]]);
    $fake = new FakeCatalog();
    if ($catalog !== []) {
        $fake->faces = $catalog;
    }
    $advances = ['Sans' => 10.0, 'Han' => 20.0, 'Bits' => 8.0, 'Wide' => 30.0];
    $shaped = [];
    foreach ($fake->faces as $family => [$source, $ranges]) {
        $shaped[$source->key()] = [$ranges, $advances[$family] ?? 10.0];
    }
    $shaper = new CharShaper($shaped, $ligatures);
    app('typography.catalogs')->extend('fake', fn () => new FakeCatalogDriver($fake));
    app('typography.shapers')->extend('chars', fn () => new CharShaperDriver($shaper));
    app('typography.faces')->extend('blank', fn () => new BlankFaceDriver(null, $faces));
    app('typography.breakers')->extend('space', fn () => new SpaceLineBreakerDriver());

    return $shaper;
}

/** @return list<array{int, float, float}> Each glyph of the run: its number, and its origin's x and y. */
function placedGlyphs(GlyphRun $run): array
{
    $m = $run->memory();
    $glyphs = [];
    for ($i = 0; $i < $m->count; $i++) {
        $glyphs[] = [valueAt($m->glyphs + 4 * $i, 'uint32_t'), valueAt($m->positions + 16 * $i, 'double'), valueAt($m->positions + 16 * $i + 8, 'double')];
    }

    return $glyphs;
}

/** Each line's glyph numbers, as characters, run by run in the order they are drawn. */
function drawnText(array $lines): array
{
    return array_map(
        static fn ($line): array => array_map(
            static fn (GlyphRun $run): string => implode('', array_map(static fn (array $g): string => $g[0] === 0 ? '?' : mb_chr($g[0], 'UTF-8'), placedGlyphs($run))),
            $line->runs,
        ),
        $lines,
    );
}

function sans(float $size = 16.0): Font
{
    return new Font(new FontRequest(['Sans']), $size);
}

it('shapes each stretch of one script as a range of the paragraph, the clusters of each its own bytes', function (string $driver): void {
    $shaper = paragraphApp($driver, ['Sans' => [new FontSource('/fonts/sans.otf'), [[0x20, 0x7E], [0x6F22, 0x6F22]], new FontRequest(['Sans'])]]);

    $text = Typography::set("ab \u{6F22}", sans(), 'en');
    $runs = $text->runs();

    // "ab " is Latin and 漢 is Han: two stretches, bytes 0 to 3 and 3 to 6, each shaped with the whole paragraph.
    expect(array_map(static fn (array $s): array => array_slice($s, 0, 3), $shaper->shaped))->toBe([[0, 3, '/fonts/sans.otf#0'], [3, 6, '/fonts/sans.otf#0']])
        ->and(array_column($shaper->shaped, 4))->toBe(['Latn', 'Hani'])
        ->and(drawnText($text->lines))->toBe([['ab ', "\u{6F22}"]])
        ->and(placedGlyphs($runs[1]))->toBe([[0x6F22, 30.0, 12.8]])
        ->and($text->width)->toBe(40.0);
})->with('typesetters');

it('places a stretch that ends in a ligature whole, its last cluster inside the run', function (string $driver): void {
    paragraphApp($driver, ligatures: ['fi']);

    $text = Typography::set('a fi', sans());

    // "fi" is one glyph at byte 2, advancing 20: the line is 10 + 10 + 20 wide.
    expect(drawnText($text->lines))->toBe([['a f']])
        ->and(placedGlyphs($text->runs()[0]))->toBe([[0x61, 0.0, 12.8], [0x20, 10.0, 12.8], [0x66, 20.0, 12.8]])
        ->and($text->lines[0]->width)->toBe(40.0);
})->with('typesetters');

it('breaks lines at the last space before the width, and a word wider than the width keeps a line to itself', function (string $driver): void {
    paragraphApp($driver);

    $text = Typography::set('aa bb cccccc dd', sans(), width: 55.0);

    // "aa bb " is 60 wide with its space, 50 without: it fits. "cccccc " is 60 and keeps its own line.
    expect(drawnText($text->lines))->toBe([['aa bb '], ['cccccc '], ['dd']])
        ->and(array_map(static fn ($line): float => $line->width, $text->lines))->toBe([50.0, 60.0, 20.0])
        ->and(array_map(static fn ($line): float => $line->top, $text->lines))->toBe([0.0, 16.0, 32.0])
        ->and(array_map(static fn ($line): float => $line->baseline, $text->lines))->toBe([12.8, 16.0 + 12.8, 32.0 + 12.8])
        ->and([$text->width, $text->height])->toBe([55.0, 48.0]);
})->with('typesetters');

it('ends a paragraph at a line feed, drops a carriage return, and sets an empty paragraph as a line of the font', function (string $driver): void {
    paragraphApp($driver);

    $text = Typography::set("ab\r\n\ncd", sans());

    expect(drawnText($text->lines))->toBe([['ab'], [], ['cd']])
        ->and(array_map(static fn ($line): array => [$line->top, $line->height], $text->lines))->toBe([[0.0, 16.0], [16.0, 16.0], [32.0, 16.0]])
        ->and($text->width)->toBe(20.0);
})->with('typesetters');

it('aligns each line in the width, its hanging spaces outside it', function (string $driver, TextAlignment $alignment, array $lefts): void {
    paragraphApp($driver);

    $text = Typography::set('aaaa bb', sans(), width: 45.0, alignment: $alignment);

    // "aaaa " is 40 of content and a hanging space; "bb" is 20.
    expect(array_map(static fn ($line): float => $line->left, $text->lines))->toBe($lefts)
        ->and(placedGlyphs($text->lines[1]->runs[0])[0][1])->toBe($lefts[1]);
})->with('typesetters')->with([
    'left' => [TextAlignment::LEFT, [0.0, 0.0]],
    'right' => [TextAlignment::RIGHT, [5.0, 25.0]],
    'center' => [TextAlignment::CENTER, [2.5, 12.5]],
]);

it('aligns lines with no width in the widest of them', function (string $driver): void {
    paragraphApp($driver);

    $text = Typography::set("aaaa\nbb", sans(), alignment: TextAlignment::RIGHT);

    expect(array_map(static fn ($line): float => $line->left, $text->lines))->toBe([0.0, 20.0])
        ->and($text->width)->toBe(40.0);
})->with('typesetters');

it('makes a line as tall as its tallest face: the largest ascent above the baseline, the largest descent and gap below', function (string $driver): void {
    $sans = new FontSource('/fonts/sans.otf');
    $han = new FontSource('/fonts/han.otf');
    paragraphApp($driver, faces: [
        $sans->key() => new BlankFace($sans),
        $han->key() => new BlankFace($han, line: [1.0, 0.25, 0.25]),
    ]);

    $text = Typography::set("ab \u{6F22}\nab", sans(20.0));

    // Sans at 20: 16 above, 4 below. Han at 20: 20 above, 5 + 5 below. The second line is Sans alone.
    expect(array_map(static fn ($line): array => [$line->top, $line->baseline, $line->height], $text->lines))->toBe([[0.0, 20.0, 30.0], [30.0, 46.0, 20.0]])
        ->and(drawnText($text->lines))->toBe([['ab ', "\u{6F22}"], ['ab']]);
})->with('typesetters');

it('shapes a range the font\'s face lacks again with the face the catalog has for it, as the same range', function (string $driver): void {
    $shaper = paragraphApp($driver, [
        'Sans' => [new FontSource('/fonts/sans.otf'), [[0x20, 0x7E]], new FontRequest(['Sans'])],
        'Han' => [new FontSource('/fonts/han.otf'), [[0x6F22, 0x6F22]], new FontRequest(['Han'])],
        'Accents' => [new FontSource('/fonts/accents.otf'), [[0xE0, 0xFF]], new FontRequest(['Accents'])],
    ]);

    $text = Typography::set("a\u{E9}b", sans());

    // One Latin stretch: Sans lacks é (bytes 1 to 3), Accents has it, and "a" and "b" are shaped again around it.
    expect(array_map(static fn (array $s): array => array_slice($s, 0, 3), $shaper->shaped))->toBe([
        [0, 4, '/fonts/sans.otf#0'], [1, 3, '/fonts/accents.otf#0'], [0, 1, '/fonts/sans.otf#0'], [3, 4, '/fonts/sans.otf#0'],
    ])
        ->and(drawnText($text->lines))->toBe([['a', "\u{E9}", 'b']])
        ->and(array_map(static fn (GlyphRun $run): string => $run->source()->key(), $text->runs()))->toBe(['/fonts/sans.otf#0', '/fonts/accents.otf#0', '/fonts/sans.otf#0'])
        ->and(array_map(static fn (GlyphRun $run): float => placedGlyphs($run)[0][1], $text->runs()))->toBe([0.0, 10.0, 20.0]);
})->with('typesetters');

it('passes over a face that has the character and lacks the font\'s size, and takes the next', function (string $driver): void {
    $bits = new FontSource('/fonts/bits-12.otf');
    $han = new FontSource('/fonts/han.otf');
    $shaper = paragraphApp($driver, [
        'Sans' => [new FontSource('/fonts/sans.otf'), [[0x20, 0x7E]], new FontRequest(['Sans'])],
        'Bits' => [$bits, [[0x6F22, 0x6F22]], new FontRequest(['Bits'])],
        'Han' => [$han, [[0x6F22, 0x6F22]], new FontRequest(['Han'])],
    ], [$bits->key() => new BlankFace($bits, outlines: false, sizes: [12.0])]);

    $text = Typography::set("\u{6F22}", sans());

    expect(array_column($shaper->shaped, 2))->toBe(['/fonts/sans.otf#0', '/fonts/han.otf#0'])
        ->and($text->runs()[0]->source()->key())->toBe($han->key());
})->with('typesetters');

it('passes over a face that has the range\'s first character and not its second', function (string $driver): void {
    $shaper = paragraphApp($driver, [
        'Sans' => [new FontSource('/fonts/sans.otf'), [[0x20, 0x7E]], new FontRequest(['Sans'])],
        'Han' => [new FontSource('/fonts/han.otf'), [[0x6F22, 0x6F22]], new FontRequest(['Han'])],
        'Wide' => [new FontSource('/fonts/wide.otf'), [[0x5B57, 0x5B57], [0x6F22, 0x6F22]], new FontRequest(['Wide'])],
    ]);

    $text = Typography::set("\u{6F22}\u{5B57}", sans());

    // Sans lacks bytes 0 to 6. Han has 漢 and not 字, so its shaping of the range lacks something; Wide has both.
    expect(array_column($shaper->shaped, 2))->toBe(['/fonts/sans.otf#0', '/fonts/han.otf#0', '/fonts/wide.otf#0'])
        ->and(drawnText($text->lines))->toBe([["\u{6F22}\u{5B57}"]])
        ->and($text->width)->toBe(60.0);
})->with('typesetters');

it('draws the font\'s own missing glyph where no face serves', function (string $driver): void {
    paragraphApp($driver);

    $text = Typography::set("a\u{E9}b", sans());

    expect(drawnText($text->lines))->toBe([['a?b']])
        ->and($text->runs()[0]->source()->key())->toBe('/fonts/sans.otf#0');
})->with('typesetters');

it('keeps a shaped paragraph, so setting it again at another width shapes nothing', function (string $driver): void {
    $shaper = paragraphApp($driver);

    $wide = Typography::set('aa bb', sans());
    $shaped = count($shaper->shaped);
    $narrow = Typography::set('aa bb', sans(), width: 30.0);

    expect(count($shaper->shaped))->toBe($shaped)
        ->and(drawnText($wide->lines))->toBe([['aa bb']])
        ->and(drawnText($narrow->lines))->toBe([['aa '], ['bb']]);
})->with('typesetters');

it('does not answer a kept paragraph for the same text and font in another language or direction', function (string $driver): void {
    $shaper = paragraphApp($driver);

    Typography::set('ab', sans(), 'en');
    Typography::set('ab', sans(), 'fr');
    Typography::set('ab', sans(), 'fr', direction: TextDirection::RIGHT_TO_LEFT);
    Typography::set('ab', sans(), 'fr');

    expect(array_map(static fn (array $s): string => $s[5], $shaper->shaped))->toBe(['en', 'fr', 'fr']);
})->with('typesetters');

it('keeps at most typography.kept paragraphs, the least recently used out first', function (string $driver): void {
    $shaper = paragraphApp($driver, kept: 2);

    Typography::set('a', sans());
    Typography::set('b', sans());
    Typography::set('a', sans());
    Typography::set('c', sans());
    Typography::set('a', sans());
    Typography::set('b', sans());

    // a, b, a kept, c puts out b, a kept, b shaped again.
    expect(array_map(static fn (array $s): int => $s[1], $shaper->shaped))->toBe([1, 1, 1, 1]);
})->with('typesetters');

it('sets a right-to-left paragraph from the right, its stretches drawn last first', function (string $driver): void {
    $hebrew = new FontSource('/fonts/hebrew.otf');
    $shaper = paragraphApp($driver, [
        'Sans' => [$hebrew, [[0x20, 0x7E], [0x05D0, 0x05EA]], new FontRequest(['Sans'])],
    ]);

    $text = Typography::set("\u{05D0}\u{05D1} ab", sans(), width: 100.0, direction: TextDirection::RIGHT_TO_LEFT);

    // The paragraph is right to left: "אב " at level 1 and "ab" at level 2. Drawn: "ab", then " בא" from the left.
    expect(array_map(static fn (array $s): array => [$s[0], $s[1], $s[3]], $shaper->shaped))->toBe([
        [0, 5, TextDirection::RIGHT_TO_LEFT], [5, 7, TextDirection::LEFT_TO_RIGHT],
    ])
        ->and(drawnText($text->lines))->toBe([['ab', " \u{05D1}\u{05D0}"]])
        ->and($text->lines[0]->left)->toBe(50.0)
        ->and(placedGlyphs($text->runs()[0])[0][1])->toBe(50.0)
        ->and(placedGlyphs($text->runs()[1])[0][1])->toBe(70.0);
})->with('typesetters');

it('orders each line of a mixed paragraph by itself after the lines are fitted', function (string $driver): void {
    paragraphApp($driver, [
        'Sans' => [new FontSource('/fonts/sans.otf'), [[0x20, 0x7E], [0x05D0, 0x05EA]], new FontRequest(['Sans'])],
    ]);

    // "ab אב גד cd": the Hebrew words and the space between are one stretch of level 1, broken after "אב ". The
    // first line's last space takes the paragraph's level by rule L1 and is drawn after the Hebrew; the second line's
    // Hebrew is drawn last letter first, then the space and "cd" at level 0.
    $text = Typography::set("ab \u{05D0}\u{05D1} \u{05D2}\u{05D3} cd", sans(), width: 65.0);

    expect(drawnText($text->lines))->toBe([['ab ', "\u{05D1}\u{05D0}", ' '], ["\u{05D3}\u{05D2}", ' ', 'cd']])
        ->and(array_map(static fn ($line): float => $line->width, $text->lines))->toBe([50.0, 50.0]);
})->with('typesetters');

it('refuses a width that is not a finite number above 0', function (float $width): void {
    paragraphApp('php');

    expect(fn () => Typography::set('a', sans(), width: $width))
        ->toThrow(TypographyException::class, 'A width to set text in is a finite number above 0, got ');
})->with([0.0, -1.0, INF, NAN]);
