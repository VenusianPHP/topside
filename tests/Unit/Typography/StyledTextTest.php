<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Font;
use Surface\Typography\PlacedRun;
use Surface\Typography\StyledText;
use Surface\Typography\TypesetLine;
use Surface\Typography\Typography;
use Venusian\Topside\Tests\Fakes\Typography\BlankFace;

/*
| A styled text, and Typography::setStyled() over it: several fonts and paints in one paragraph, with the c and the php
| typesetter and text orderer over the fakes of paragraphApp(). Every number is worked by hand: a glyph of 'Sans'
| advances 10 and of 'Wide' 30, whatever its size, and a face's ascent and descent are 0.8 and 0.2 of a size.
*/

dataset('typesetters', ['php', 'c']);

/** The line's runs, each as the bytes of the text it holds and its paint. @return list<array{int, int, ?Paint}> */
function paintedBytes(TypesetLine $line): array
{
    return array_map(static fn (PlacedRun $placed): array => [$placed->from, $placed->to, $placed->paint], $line->placed);
}

/** Every glyph of the line, run by run. @return list<array{int, float, float}> */
function lineGlyphs(TypesetLine $line): array
{
    return array_merge(...array_map(placedGlyphs(...), $line->runs));
}

/** A catalog whose 'Sans' has ASCII and Hebrew. @return array<string, array{FontSource, list<array{int, int}>, FontRequest}> */
function hebrewCatalog(): array
{
    return ['Sans' => [new FontSource('/fonts/hebrew.otf'), [[0x20, 0x7E], [0x05D0, 0x05EA]], new FontRequest(['Sans'])]];
}

/** A catalog of 'Sans' and 'Wide', both with ASCII. @return array<string, array{FontSource, list<array{int, int}>, FontRequest}> */
function wideCatalog(): array
{
    return [
        'Sans' => [new FontSource('/fonts/sans.otf'), [[0x20, 0x7E]], new FontRequest(['Sans'])],
        'Wide' => [new FontSource('/fonts/wide.otf'), [[0x20, 0x7E]], new FontRequest(['Wide'])],
    ];
}

it('holds the text added to it as spans, neighbors of one font and one paint joined', function (): void {
    [$base, $large, $ink, $red] = [sans(), sans(20.0), new Color(0.0, 0.0, 0.0), new Color(1.0, 0.0, 0.0)];
    $text = Typography::styled($base, $ink);

    expect([$text->text(), $text->spans()])->toBe(['', []])
        ->and($text->add('ab'))->toBe($text)
        ->and($text->add('')->add('cd')->add('ef', $large)->add('gh', $large, $red)->text())->toBe('abcdefgh')
        ->and($text->spans())->toBe([[0, 4, $base, $ink], [4, 6, $large, $ink], [6, 8, $large, $red]]);
});

it('styles bytes over what they had, a null leaving it, and joins what becomes the same', function (): void {
    [$base, $large, $red, $blue] = [sans(), sans(20.0), new Color(1.0, 0.0, 0.0), new Color(0.0, 0.0, 1.0)];
    $text = (new StyledText($base))->add('abcdefgh');

    expect($text->style(2, 6, $large))->toBe($text)
        ->and($text->style(4, 8, paint: $red)->spans())->toBe([[0, 2, $base, null], [2, 4, $large, null], [4, 6, $large, $red], [6, 8, $base, $red]])
        ->and($text->style(5, 7, paint: $blue)->spans())->toBe([[0, 2, $base, null], [2, 4, $large, null], [4, 5, $large, $red], [5, 6, $large, $blue], [6, 7, $base, $blue], [7, 8, $base, $red]])
        ->and($text->style(3, 3, sans(30.0), $blue)->style(0, 8)->spans())->toHaveCount(6)
        ->and($text->style(0, 8, sans(), $red)->spans())->toHaveCount(1);
});

it('gives the same spans by adding parts as by styling them', function (): void {
    [$base, $large, $red] = [sans(), sans(20.0), new Color(1.0, 0.0, 0.0)];

    expect((new StyledText($base))->add('ab')->add('cd', $large, $red)->add('ef')->spans())
        ->toBe((new StyledText($base))->add('abcdef')->style(2, 4, $large, $red)->spans());
});

it('refuses text that is not UTF-8, and leaves what it held', function (): void {
    $text = (new StyledText(sans()))->add('a');

    expect(fn () => $text->add("\xC3"))->toThrow(TypographyException::class, 'A text to set is UTF-8.')
        ->and($text->text())->toBe('a');
});

it('refuses to style bytes that are not the text\'s, or an end inside a character', function (int $from, int $to, string $message): void {
    // "aéb" is four bytes, é bytes 1 and 2.
    $text = (new StyledText(sans()))->add("a\u{E9}b");

    expect(fn () => $text->style($from, $to, sans(20.0)))->toThrow(TypographyException::class, $message);
})->with([
    [-1, 2, "Bytes -1 up to 2 are not a range of the text's 4 bytes."],
    [0, 5, "Bytes 0 up to 5 are not a range of the text's 4 bytes."],
    [3, 1, "Bytes 3 up to 1 are not a range of the text's 4 bytes."],
    [2, 4, 'Bytes 2 up to 4 are not whole characters: byte 2 is inside one.'],
    [0, 2, 'Bytes 0 up to 2 are not whole characters: byte 2 is inside one.'],
]);

it('takes a paragraph as a range of the text, every offset a byte of the text given', function (string $driver, string $text, array $lines): void {
    paragraphApp($driver);

    expect(array_map(static fn (TypesetLine $line): array => [$line->from, $line->to], Typography::set($text, sans())->lines))->toBe($lines);
})->with('typesetters')->with([
    'a carriage return and line feed' => ["ab\r\ncd", [[0, 2], [4, 6]]],
    'a line feed' => ["ab\ncd", [[0, 2], [3, 5]]],
    'a carriage return' => ["ab\rcd", [[0, 2], [3, 5]]],
    'a line feed and then a carriage return' => ["ab\n\rcd", [[0, 2], [3, 3], [4, 6]]],
    'a separator at the end' => ["ab\r\n", [[0, 2], [4, 4]]],
    'a separator alone' => ["\r", [[0, 0], [1, 1]]],
    'no text' => ['', [[0, 0]]],
]);

it('answers each run\'s bytes, place, direction and paragraph', function (string $driver): void {
    paragraphApp($driver);

    $placed = Typography::set("ab\ncd ef", sans(), width: 35.0)->lines[2]->placed[0];

    // "cd ef" starts at byte 3; "ef" is its bytes 3 to 5, on the third line.
    expect([$placed->from, $placed->to, $placed->left, $placed->advance, $placed->direction, $placed->base, $placed->paint])->toBe([6, 8, 0.0, 20.0, TextDirection::LEFT_TO_RIGHT, 3, null])
        ->and([$placed->shaped->from(), $placed->shaped->to()])->toBe([0, 5]);
})->with('typesetters');

it('cuts a paragraph where its font changes before it is shaped, and fits its lines over every part', function (string $driver): void {
    $shaper = paragraphApp($driver, wideCatalog());
    $text = Typography::styled(sans())->add('aa ')->add('bb', new Font(new FontRequest(['Wide']), 32.0));

    $one = Typography::setStyled($text, width: 90.0);
    $two = Typography::setStyled($text, width: 85.0);

    // "aa " is 30 of Sans and "bb" 60 of Wide: 90 together.
    expect(array_map(static fn (array $s): array => array_slice($s, 0, 3), $shaper->shaped))->toBe([[0, 3, '/fonts/sans.otf#0'], [3, 5, '/fonts/wide.otf#0']])
        ->and(drawnText($one->lines))->toBe([['aa ', 'bb']])
        ->and(array_map(static fn (PlacedRun $placed): array => [$placed->run->size(), $placed->left, $placed->advance], $one->lines[0]->placed))->toBe([[16.0, 0.0, 30.0], [32.0, 30.0, 60.0]])
        ->and(drawnText($two->lines))->toBe([['aa '], ['bb']]);
})->with('typesetters');

it('cuts where the size changes, and not where two fonts are the same', function (string $driver): void {
    $shaper = paragraphApp($driver);

    Typography::setStyled(Typography::styled(sans())->add('ab')->add('cd', sans())->add('ef', sans(20.0), new Color(1.0, 0.0, 0.0))->add('gh', sans(20.0)));

    expect(array_map(static fn (array $s): array => array_slice($s, 0, 2), $shaper->shaped))->toBe([[0, 4], [4, 8]]);
})->with('typesetters');

it('cuts each paragraph\'s stretches at its own fonts', function (string $driver): void {
    $shaper = paragraphApp($driver, hebrewCatalog());

    // Bytes 3 to 8 are large: the "b" of the second paragraph, the separator and the first letter of the third, whose
    // two letters are right to left.
    $text = Typography::styled(sans())->add("a\nab\r\n\u{05D0}\u{05D1}")->style(3, 8, sans(20.0));
    $lines = Typography::setStyled($text)->lines;

    expect(array_map(static fn (array $s): array => array_slice($s, 0, 2), $shaper->shaped))->toBe([[0, 1], [0, 1], [1, 2], [0, 2], [2, 4]])
        ->and(array_map(static fn (TypesetLine $line): array => array_map(static fn (PlacedRun $p): array => [$p->from, $p->to, $p->run->size()], $line->placed), $lines))->toBe([
            [[0, 1, 16.0]],
            [[2, 3, 16.0], [3, 4, 20.0]],
            [[8, 10, 16.0], [6, 8, 20.0]],
        ]);
})->with('typesetters');

it('falls back for a part by that part\'s own font', function (string $driver): void {
    paragraphApp($driver, [
        'Sans' => [new FontSource('/fonts/sans.otf'), [[0x20, 0x7E]], new FontRequest(['Sans'])],
        'Wide' => [new FontSource('/fonts/wide.otf'), [[0x6F22, 0x6F22]], new FontRequest(['Wide'])],
        'Han' => [new FontSource('/fonts/han.otf'), [[0x6F22, 0x6F22]], new FontRequest(['Han'])],
    ]);

    $text = Typography::styled(sans())->add("\u{6F22}")->add("\u{6F22}", new Font(new FontRequest(['Sans', 'Han']), 20.0));
    $runs = Typography::setStyled($text)->runs();

    expect(array_map(static fn ($run): array => [$run->source()->key(), $run->size()], $runs))->toBe([['/fonts/wide.otf#0', 16.0], ['/fonts/han.otf#0', 20.0]]);
})->with('typesetters');

it('cuts a run where its paint changes and shapes it once, each glyph where it is with no paint', function (string $driver): void {
    $shaper = paragraphApp($driver);
    [$red, $blue] = [new Color(1.0, 0.0, 0.0), new Color(0.0, 0.0, 1.0)];

    $line = Typography::setStyled(Typography::styled(sans())->add('abcd')->style(1, 3, paint: $red)->style(3, 4, paint: $blue))->lines[0];
    $plain = Typography::set('abcd', sans())->lines[0];

    expect(count($shaper->shaped))->toBe(1)
        ->and(paintedBytes($line))->toBe([[0, 1, null], [1, 3, $red], [3, 4, $blue]])
        ->and(array_map(static fn (PlacedRun $placed): array => [$placed->left, $placed->advance], $line->placed))->toBe([[0.0, 10.0], [10.0, 20.0], [30.0, 10.0]])
        ->and(lineGlyphs($line))->toBe(lineGlyphs($plain));
})->with('typesetters');

it('hangs a space of its own paint at a line\'s end', function (string $driver): void {
    paragraphApp($driver);

    $line = Typography::setStyled(Typography::styled(sans())->add('ab')->add('  ', paint: new Color(1.0, 0.0, 0.0)))->lines[0];

    expect([count($line->placed), $line->width, $line->from, $line->to])->toBe([2, 20.0, 0, 4]);
})->with('typesetters');

it('places a right-to-left run\'s later paint to the left of its earlier one', function (string $driver): void {
    paragraphApp($driver, hebrewCatalog());
    $red = new Color(1.0, 0.0, 0.0);
    $hebrew = "\u{05D0}\u{05D1}\u{05D2}\u{05D3}";

    $line = Typography::setStyled(Typography::styled(sans())->add($hebrew)->style(4, 8, paint: $red), direction: TextDirection::RIGHT_TO_LEFT)->lines[0];

    expect(paintedBytes($line))->toBe([[4, 8, $red], [0, 4, null]])
        ->and(array_map(static fn (PlacedRun $placed): float => $placed->left, $line->placed))->toBe([0.0, 20.0])
        ->and(lineGlyphs($line))->toBe(lineGlyphs(Typography::set($hebrew, sans(), direction: TextDirection::RIGHT_TO_LEFT)->lines[0]))
        ->and([$line->from, $line->to])->toBe([0, 8]);
})->with('typesetters');

it('gives a cluster of two paints whole to its first byte\'s run', function (string $driver): void {
    paragraphApp($driver, ligatures: ['fi']);
    [$red, $blue] = [new Color(1.0, 0.0, 0.0), new Color(0.0, 0.0, 1.0)];

    // "fi" is one glyph, bytes 1 and 2.
    $line = Typography::setStyled(Typography::styled(sans(), $red)->add('afib')->style(2, 4, paint: $blue))->lines[0];
    $third = Typography::setStyled(Typography::styled(sans(), $red)->add('afib')->style(2, 3, paint: $blue))->lines[0];
    $alone = Typography::setStyled(Typography::styled(sans(), $red)->add('fi')->style(1, 2, paint: $blue))->lines[0];

    expect(paintedBytes($line))->toBe([[0, 3, $red], [3, 4, $blue]])
        ->and(drawnText([$line]))->toBe([['af', 'b']])
        ->and(array_map(static fn (PlacedRun $placed): float => $placed->left, $line->placed))->toBe([0.0, 30.0])
        ->and(paintedBytes($third))->toBe([[0, 4, $red]])
        ->and(paintedBytes($alone))->toBe([[0, 2, $red]]);
})->with('typesetters');

it('gives a right-to-left cluster of two paints whole to its first byte\'s run', function (string $driver): void {
    paragraphApp($driver, hebrewCatalog(), ligatures: ["\u{05D1}\u{05D2}"]);
    [$red, $blue] = [new Color(1.0, 0.0, 0.0), new Color(0.0, 0.0, 1.0)];

    // The second and third letters are one glyph, bytes 2 to 6.
    $line = Typography::setStyled(Typography::styled(sans(), $red)->add("\u{05D0}\u{05D1}\u{05D2}\u{05D3}")->style(4, 8, paint: $blue), direction: TextDirection::RIGHT_TO_LEFT)->lines[0];

    expect(paintedBytes($line))->toBe([[6, 8, $blue], [0, 6, $red]])
        ->and(drawnText([$line]))->toBe([["\u{05D3}", "\u{05D1}\u{05D0}"]]);
})->with('typesetters');

it('keeps a cluster a line ends inside whole on that line', function (string $driver): void {
    paragraphApp($driver, ligatures: [' b']);

    // " b" is one glyph 20 wide, bytes 2 and 3, and a line may end after byte 2.
    $lines = Typography::set('aa bb', sans(), width: 25.0)->lines;

    expect(array_map(static fn (TypesetLine $line): array => [$line->from, $line->to], $lines))->toBe([[0, 4], [4, 5]])
        ->and(drawnText($lines))->toBe([['aa '], ['b']])
        ->and($lines[0]->width)->toBe(40.0);
})->with('typesetters');

it('makes no line of bytes the cluster before them holds', function (string $driver): void {
    paragraphApp($driver, ligatures: [' b']);

    $lines = Typography::set('a b', sans(), width: 5.0)->lines;

    expect(array_map(static fn (TypesetLine $line): array => [$line->from, $line->to], $lines))->toBe([[0, 3]])
        ->and(drawnText($lines))->toBe([['a ']]);
})->with('typesetters');

it('keeps whole a cluster that a line\'s order would divide', function (string $driver): void {
    paragraphApp($driver, hebrewCatalog(), ligatures: ["\u{05D1} "]);

    // The line ends with a space of a right-to-left stretch, which takes the paragraph's direction by rule L1 and is a
    // stretch of its own at byte 4, inside the cluster of bytes 2 to 5.
    $lines = Typography::set("\u{05D0}\u{05D1} \u{05D2}\u{05D3}", sans(), width: 35.0)->lines;

    expect(array_map(paintedBytes(...), $lines))->toBe([[[0, 5, null]], [[5, 9, null]]])
        ->and(drawnText($lines)[0])->toBe(["\u{05D1}\u{05D0}"]);
})->with('typesetters');

it('makes a line as tall as its tallest part, each at its own size', function (string $driver): void {
    paragraphApp($driver);

    $lines = Typography::setStyled(Typography::styled(sans(10.0))->add('a')->add('b', sans(20.0))->add("\nc"))->lines;

    expect(array_map(static fn (TypesetLine $line): array => [$line->top, $line->baseline, $line->height], $lines))->toBe([[0.0, 16.0, 20.0], [20.0, 28.0, 10.0]]);
})->with('typesetters');

it('makes a line with no characters as tall as the font at its paragraph\'s start', function (string $driver): void {
    paragraphApp($driver);
    $heights = static fn (StyledText $text): array => array_map(static fn (TypesetLine $line): float => $line->height, Typography::setStyled($text)->lines);

    // The second paragraph is empty and starts at byte 2, the second line feed; the last one, at the text's end, takes
    // the last byte's font.
    expect($heights(Typography::styled(sans(10.0))->add("a\n\nb")->style(2, 3, sans(20.0))))->toBe([10.0, 20.0, 10.0])
        ->and($heights(Typography::styled(sans(10.0))->add('a')->add("\n", sans(20.0))))->toBe([10.0, 20.0])
        ->and($heights(Typography::styled(sans(30.0))))->toBe([30.0]);
})->with('typesetters');

it('shapes nothing for the same text and fonts in other paints, and a paragraph again for another font', function (string $driver): void {
    $shaper = paragraphApp($driver);
    $text = Typography::styled(sans())->add("ab cd\nef");

    Typography::setStyled($text);
    $shaped = count($shaper->shaped);
    Typography::setStyled($text->style(1, 4, paint: new Color(1.0, 0.0, 0.0)));
    $painted = count($shaper->shaped);
    Typography::setStyled($text->style(3, 5, sans(20.0)));

    expect([$shaped, $painted])->toBe([2, 2])
        ->and(array_map(static fn (array $s): array => array_slice($s, 0, 2), array_slice($shaper->shaped, 2)))->toBe([[0, 3], [3, 5]]);
})->with('typesetters');

it('refuses a font whose face lacks its size, naming the bytes in it', function (): void {
    $bits = new FontSource('/fonts/wide.otf');
    paragraphApp('php', wideCatalog(), [$bits->key() => new BlankFace($bits, outlines: false, sizes: [8.0, 12.0])]);

    expect(fn () => Typography::setStyled(Typography::styled(sans())->add('abc')->add('de', new Font(new FontRequest(['Wide']), 10.0))))
        ->toThrow(TypographyException::class, 'The face /fonts/wide.otf#0 has the sizes 8, 12, not 10. Bytes 3 up to 5 are in that font.');
});
