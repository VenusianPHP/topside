<?php

declare(strict_types=1);

use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\TypesetRun;
use Surface\Typography\Typesetters\CTypesetter;
use Surface\Typography\Typesetters\PHPTypesetter;
use Venusian\Topside\Tests\Fakes\Typography\BlankFace;
use Venusian\Topside\Tests\Fakes\Typography\RecordShapedRun;

/*
| The typesetter's calls over memory, the same cases for the c and the php driver: a shaped run laid in records as a
| library keeps one, a face whose every glyph is a square or a two-pixel bitmap, and break points written by hand.
| Each expected number is worked by hand.
*/

dataset('typesetters', ['php', 'c']);

/**
 * Three glyphs of the bytes 0 to 3, 64 integers a drawing unit: glyph 5 from byte 0, 10 wide; glyph 0, the face's
 * missing glyph, from byte 1, 10 wide and 1 right of its pen; glyph 6 from byte 2, 5 wide and half a unit up.
 */
function threeGlyphs(): RecordShapedRun
{
    return new RecordShapedRun([[5, 0, 640, 0, 0, 0], [0, 1, 640, 0, 64, 0], [6, 2, 320, 0, 0, 32]], 64, 0, 3);
}

/** A face whose every glyph is the square from (100, 0) to (900, 800) of its 1000-unit em. */
function squareFace(): BlankFace
{
    return new BlankFace(new FontSource('/fonts/square.otf'), true, [], squareOutline());
}

/** A face with no outlines, at size 10, whose every glyph is two pixels, 15 and 8 of a full 15, on the row above its origin. */
function pixelFace(): BlankFace
{
    return new BlankFace(new FontSource('/fonts/pixels.otf'), false, [10.0], null, lentPixels("\x0f\x08", 2, 0, -1, 15));
}

it('is made by the manager under typography.typesetter', function (): void {
    expect(typesetter('php'))->toBeInstanceOf(PHPTypesetter::class);
});

it('is the c one by its name, and by auto where the letters extension is loaded', function (): void {
    expect(typesetter('c'))->toBeInstanceOf(CTypesetter::class)
        ->and(typesetter('auto'))->toBeInstanceOf(CTypesetter::class);
});

it('is the php one by auto where the letters extension is not loaded', function (): void {
    if (extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is loaded.');
    }

    expect(typesetter('auto'))->toBeInstanceOf(PHPTypesetter::class);
});

it('puts a run\'s coverage together over a rasterizer that is not its own, from the glyphs the c typesetter keeps', function (): void {
    if (! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    topside(['typography' => ['typesetter' => 'c', 'rasterizer' => 'php']]);
    $typesetter = app('typography.typesetters')->driver();
    $face = squareFace();
    $typesetter->keepOutline($face, 5, squareOutline());
    $mask = $typesetter->mask($typesetter->place(threeGlyphs(), 0, 1, $face, 10.0, 1.5, 8.0), 1.0, MaskDepth::FOUR_BYTES);

    // The case of phase 2 below: pixel 1, phase 2, so the square is 2.5 to 10.5 across.
    expect($typesetter)->toBeInstanceOf(CTypesetter::class)
        ->and(maskBox($mask))->toBe([2, 0, 9, 8])
        ->and([$mask->stride, pixelAt($mask, 0, 0), pixelAt($mask, 0, 0, 3), pixelAt($mask, 1, 0), pixelAt($mask, 8, 0)])->toBe([36, 128, 128, 255, 128]);
});

it('refuses, as the c typesetter, a run another typesetter placed', function (): void {
    $placed = typesetter('php')->place(threeGlyphs(), 0, 3, squareFace(), 10.0, 0.0, 0.0);
    $typesetter = typesetter('c');

    expect(fn () => $typesetter->ink($placed))->toThrow(TypographyException::class, 'another typesetter')
        ->and(fn () => $typesetter->lacking($placed, null))->toThrow(TypographyException::class, 'another typesetter');
});

it('answers the ranges whose glyph is 0, each to the next cluster', function (string $driver): void {
    // Two missing glyphs in a row are one range.
    $joined = new RecordShapedRun([[0, 0, 640, 0, 0, 0], [0, 1, 640, 0, 0, 0], [7, 2, 640, 0, 0, 0]], 64, 0, 3);
    // A missing glyph whose cluster is the run's last runs to the run's end.
    $last = new RecordShapedRun([[7, 4, 640, 0, 0, 0], [0, 6, 640, 0, 0, 0]], 64, 4, 9);

    expect(typesetter($driver)->missing(threeGlyphs()))->toBe([[1, 2]])
        ->and(typesetter($driver)->missing($joined))->toBe([[0, 2]])
        ->and(typesetter($driver)->missing($last))->toBe([[6, 9]]);
})->with('typesetters');

it('answers the bytes of the cluster that holds a byte', function (string $driver, array $clusters, array $expected): void {
    $typesetter = typesetter($driver);
    $run = new RecordShapedRun(array_map(static fn (int $c): array => [1, $c, 640, 0, 0, 0], $clusters), 64, 4, 10);

    expect(array_map(static fn (int $at): array => $typesetter->cluster($run, $at), range(4, 9)))->toBe($expected);
})->with('typesetters')->with([
    'a cluster of two bytes, one of three, one of one' => [[4, 6, 9], [[4, 6], [4, 6], [6, 9], [6, 9], [6, 9], [9, 10]]],
    'right to left, the glyphs last cluster first' => [[9, 6, 4], [[4, 6], [4, 6], [6, 9], [6, 9], [6, 9], [9, 10]]],
    'two glyphs of one cluster' => [[4, 4, 7, 7], [[4, 7], [4, 7], [4, 7], [7, 10], [7, 10], [7, 10]]],
    'no glyph of the first bytes, which go with the first cluster' => [[6, 8], [[4, 8], [4, 8], [4, 8], [4, 8], [8, 10], [8, 10]]],
    'values outside the run, passed over' => [[2, 4, 6, 10, 12], [[4, 6], [4, 6], [6, 10], [6, 10], [6, 10], [6, 10]]],
    'no glyphs' => [[], array_fill(0, 6, [4, 10])],
]);

it('refuses a cluster of a byte outside the run', function (string $driver, int $at): void {
    $typesetter = typesetter($driver);

    expect(fn () => $typesetter->cluster(threeGlyphs(), $at))->toThrow(TypographyException::class, "Byte {$at} does not lie in the run's 0 up to 3.");
})->with('typesetters')->with([-1, 3]);

it('shares a cluster\'s advance equally among its characters, for a place and for a point alike', function (string $driver): void {
    // A ligature of bytes 0 and 1, 20 wide, then byte 2, 10 wide; a stop after each byte.
    $typesetter = typesetter($driver);
    $run = new RecordShapedRun([[1, 0, 1280, 0, 0, 0], [2, 2, 640, 0, 0, 0]], 64, 0, 3);
    $stops = breakPoints("\x01\x01\x01");
    $point = static fn (float $distance): array => $typesetter->stop($run, 0, 3, $distance, $stops, 1);

    expect(array_map(static fn (int $at): float => $typesetter->reach($run, 0, $at, $stops, 1), [0, 1, 2, 3]))->toBe([0.0, 10.0, 20.0, 30.0])
        ->and($typesetter->reach($run, 1, 3, $stops, 1))->toBe(20.0)
        ->and(array_map($point, [2.0, 7.0, 12.0, 17.0]))->toBe([[0, true], [1, false], [1, true], [2, false]])
        ->and(array_map($point, [5.0, -INF, 30.0, INF]))->toBe([[0, true], [0, true], [3, false], [3, false]]);
})->with('typesetters');

it('reads a right-to-left run along the text', function (string $driver): void {
    $typesetter = typesetter($driver);
    $run = new RecordShapedRun([[3, 6, 320, 0, 0, 0], [2, 5, 640, 0, 0, 0], [1, 4, 1280, 0, 0, 0]], 64, 4, 7);
    $stops = breakPoints(str_repeat("\x01", 7));

    expect(array_map(static fn (int $at): float => $typesetter->reach($run, 4, $at, $stops, 1), [4, 5, 6, 7]))->toBe([0.0, 20.0, 30.0, 35.0])
        ->and($typesetter->stop($run, 4, 7, 34.0, $stops, 1))->toBe([7, false])
        ->and($typesetter->stop($run, 5, 7, 1.0, $stops, 1))->toBe([5, true]);
})->with('typesetters');

it('answers the stops of a character a range cuts, and puts no point in one of no width', function (string $driver): void {
    $typesetter = typesetter($driver);
    // A letter at 0, 10 wide; its accent at 1 and 2, a cluster of its own 4 wide; a letter at 3, 10 wide.
    $apart = new RecordShapedRun([[1, 0, 640, 0, 0, 0], [2, 1, 256, 0, 0, 0], [3, 3, 640, 0, 0, 0]], 64, 0, 4);
    $accent = breakPoints("\x00\x00\x01\x01");
    $flat = new RecordShapedRun([[1, 0, 640, 0, 0, 0], [2, 1, 0, 0, 0, 0], [3, 2, 640, 0, 0, 0], [4, 3, 0, 0, 0, 0]], 64, 0, 4);
    $each = breakPoints("\x01\x01\x01\x01");

    expect($typesetter->stop($apart, 1, 4, 1.0, $accent, 1))->toBe([0, true])
        ->and($typesetter->stop($apart, 1, 4, 3.0, $accent, 1))->toBe([3, false])
        ->and($typesetter->stop($apart, 0, 1, 9.0, $accent, 1))->toBe([3, false])
        ->and($typesetter->stop($flat, 0, 4, 10.0, $each, 1))->toBe([2, true])
        ->and($typesetter->stop($flat, 0, 4, 20.0, $each, 1))->toBe([3, false])
        ->and($typesetter->stop($flat, 3, 4, 5.0, $each, 1))->toBe([3, true])
        ->and($typesetter->stop($flat, 2, 2, 5.0, $each, 1))->toBe([2, true]);
})->with('typesetters');

it('finds one place for a byte, whatever the clusters', function (string $driver, array $clusters, array $reaches): void {
    $typesetter = typesetter($driver);
    $run = new RecordShapedRun(array_map(static fn (int $c): array => [1, $c, 384, 0, 0, 0], $clusters), 64, 4, 10);
    // Byte 6 is inside a character.
    $stops = breakPoints("\x01\x01\x01\x01\x01\x00\x01\x01\x01\x01");

    expect(array_map(static fn (int $at): float => $typesetter->reach($run, 4, $at, $stops, 1), range(4, 10)))->toBe($reaches);
})->with('typesetters')->with([
    // Each glyph is 6 wide.
    'two glyphs of one cluster' => [[4, 4, 7, 7], [0.0, 6.0, 6.0, 12.0, 16.0, 20.0, 24.0]],
    'no glyph of the first bytes' => [[6, 8], [0.0, 2.0, 2.0, 4.0, 6.0, 9.0, 12.0]],
    'values outside the run, passed over' => [[2, 4, 10], [0.0, 1.2, 1.2, 2.4, 3.6, 4.8, 6.0]],
    'no glyphs' => [[], array_fill(0, 7, 0.0)],
]);

it('answers the stops around a byte, held within the text', function (string $driver): void {
    $typesetter = typesetter($driver);
    $stops = breakPoints("\x00\x01\x01\x00\x00\x01");

    expect(array_map(static fn (int $at): array => $typesetter->around($stops, 1, $at), range(0, 6)))
        ->toBe([[0, 0, 2], [0, 0, 2], [2, 0, 3], [3, 2, 6], [3, 2, 6], [3, 2, 6], [6, 3, 6]])
        ->and($typesetter->around($typesetter->breakMemory(0), 1, 0))->toBe([0, 0, 0]);
})->with('typesetters');

it('refuses caret stops that are not the run\'s, and a distance that is not a number', function (string $driver): void {
    $typesetter = typesetter($driver);
    [$run, $stops] = [threeGlyphs(), breakPoints("\x01\x01\x01")];

    expect(fn () => $typesetter->reach($run, 2, 1, $stops, 1))->toThrow(TypographyException::class, 'Bytes 2 up to 1 do not lie')
        ->and(fn () => $typesetter->reach($run, 0, 3, breakPoints("\x01\x01"), 1))->toThrow(TypographyException::class, 'Caret stops hold 2 bytes, need 3.')
        ->and(fn () => $typesetter->reach($run, 0, 3, new BreakMemory(0, 3, new stdClass()), 1))->toThrow(TypographyException::class, 'address 0')
        ->and(fn () => $typesetter->reach($run, 0, 3, $stops, 256))->toThrow(TypographyException::class, 'got 256')
        ->and(fn () => $typesetter->stop($run, 0, 4, 1.0, $stops, 1))->toThrow(TypographyException::class, 'Bytes 0 up to 4 do not lie')
        ->and(fn () => $typesetter->stop($run, 0, 3, NAN, $stops, 1))->toThrow(TypographyException::class, 'is a number')
        ->and(fn () => $typesetter->around($stops, 1, 4))->toThrow(TypographyException::class, 'Byte 4 is not within 0 and 3.')
        ->and(fn () => $typesetter->around($stops, 1, -1))->toThrow(TypographyException::class, 'Byte -1 is not within 0 and 3.');
})->with('typesetters');

it('adds the advances of the glyphs from a range of bytes', function (string $driver): void {
    // 640 + 640 + 320 = 1600 of 64 a unit is 25; bytes 1 to 3 are 960, 15.
    expect(typesetter($driver)->advance(threeGlyphs(), 0, 3))->toBe(25.0)
        ->and(typesetter($driver)->advance(threeGlyphs(), 1, 3))->toBe(15.0);
})->with('typesetters');

it('places the glyphs of a range from its origin, each moved by the advances before it', function (string $driver): void {
    $run = typesetter($driver)->place(threeGlyphs(), 0, 3, squareFace(), 10.0, 1.0, 8.0);
    $memory = $run->memory();

    // Glyph 0's offset of 64 is 1 right; glyph 6's pen is 1280 on, 20, and its offset of 32 up is half a unit up.
    expect($run)->toBeInstanceOf(TypesetRun::class)
        ->and([$run->count(), $run->size(), $run->face()->source()->key()])->toBe([3, 10.0, '/fonts/square.otf#0'])
        ->and([valueAt($memory->glyphs, 'uint32_t'), valueAt($memory->glyphs + 4, 'uint32_t'), valueAt($memory->glyphs + 8, 'uint32_t')])->toBe([5, 0, 6])
        ->and([valueAt($memory->positions, 'double'), valueAt($memory->positions + 8, 'double')])->toBe([1.0, 8.0])
        ->and([valueAt($memory->positions + 16, 'double'), valueAt($memory->positions + 24, 'double')])->toBe([12.0, 8.0])
        ->and([valueAt($memory->positions + 32, 'double'), valueAt($memory->positions + 40, 'double')])->toBe([21.0, 7.5]);
})->with('typesetters');

it('places only the glyphs whose cluster lies in the range', function (string $driver): void {
    $memory = typesetter($driver)->place(threeGlyphs(), 1, 3, squareFace(), 10.0, 1.0, 8.0)->memory();

    expect($memory->count)->toBe(2)
        ->and([valueAt($memory->glyphs, 'uint32_t'), valueAt($memory->glyphs + 4, 'uint32_t')])->toBe([0, 6])
        ->and([valueAt($memory->positions, 'double'), valueAt($memory->positions + 16, 'double'), valueAt($memory->positions + 24, 'double')])->toBe([2.0, 11.0, 7.5]);
})->with('typesetters');

it('refuses a range outside the run\'s', function (string $driver): void {
    $typesetter = typesetter($driver);

    expect(fn () => $typesetter->place(threeGlyphs(), 0, 4, squareFace(), 10.0, 0.0, 0.0))->toThrow(TypographyException::class)
        ->and(fn () => $typesetter->advance(threeGlyphs(), 2, 1))->toThrow(TypographyException::class);
})->with('typesetters');

it('ends lines at the last place they may end within the width, and wherever they must', function (string $driver, string $breaks, float $width, array $ends): void {
    // Bytes 0, 1 and 2 are 10, 10 and 5 wide.
    expect(typesetter($driver)->fit('abc', [threeGlyphs()], breakPoints($breaks), new BreakValues(1, 2), $width))->toBe($ends);
})->with('typesetters')->with([
    'past the width at a place it may end, with none before' => ["\x00\x01\x02", 15.0, [2, 3]],
    'within the width' => ["\x00\x01\x02", 25.0, [3]],
    'with no width' => ["\x00\x01\x00", INF, [3]],
    'past the width with no place after the last it may end' => ["\x01\x00\x00", 15.0, [1, 3]],
    'where it must, within the width' => ["\x02\x00\x00", 100.0, [1, 3]],
]);

it('makes zeroed break memory for a line breaker to write into, and fits from it', function (string $driver): void {
    $typesetter = typesetter($driver);
    $breaker = lineBreaker($driver);
    $empty = $typesetter->breakMemory(0);
    $memory = $typesetter->breakMemory(3);

    expect([$empty->address, $empty->length])->toBe([0, 0])
        ->and($typesetter->fit('', [], $empty, $breaker->breaks('', 'en', $empty), 15.0))->toBe([])
        ->and($memory->length)->toBe(3)
        ->and($memory->address)->not->toBe(0)
        ->and([valueAt($memory->address, 'uint8_t'), valueAt($memory->address + 1, 'uint8_t'), valueAt($memory->address + 2, 'uint8_t')])->toBe([0, 0, 0]);

    $values = $breaker->breaks('a b', 'en', $memory);

    expect($typesetter->fit('a b', [threeGlyphs()], $memory, $values, 15.0))->toBe([2, 3]);

    $forced = $typesetter->breakMemory(3);
    $forcedValues = $breaker->breaks("a\nb", 'en', $forced);

    expect($typesetter->fit("a\nb", [threeGlyphs()], $forced, $forcedValues, 100.0))->toBe([2, 3]);
})->with('typesetters');

it('refuses invalid break memory lengths, and fitting with broken break memory or a short buffer', function (string $driver): void {
    $typesetter = typesetter($driver);

    expect(fn () => $typesetter->breakMemory(-1))->toThrow(TypographyException::class)
        ->and(fn () => $typesetter->breakMemory(4294967296))->toThrow(TypographyException::class)
        ->and(fn () => $typesetter->fit('abc', [threeGlyphs()], new BreakMemory(0, 3, new stdClass()), new BreakValues(1, 2), 15.0))->toThrow(TypographyException::class)
        ->and(fn () => $typesetter->fit('abc', [threeGlyphs()], breakPoints('xx'), new BreakValues(1, 2), 15.0))->toThrow(TypographyException::class, 'Break memory holds 2 bytes, need 3.')
        ->and(fn () => $typesetter->fit("a\xFFc", [threeGlyphs()], breakPoints('xxx'), new BreakValues(1, 2), 15.0))->toThrow(TypographyException::class, 'A paragraph to fit is UTF-8.')
        ->and(fn () => lineBreaker($driver)->breaks('abc', 'en', $typesetter->breakMemory(2)))->toThrow(TypographyException::class);
})->with('typesetters');

it('adds each byte\'s width from every run, in the order of the text', function (string $driver): void {
    $first = new RecordShapedRun([[5, 0, 640, 0, 0, 0], [0, 1, 640, 0, 64, 0]], 64, 0, 2);
    $second = new RecordShapedRun([[6, 2, 320, 0, 0, 32]], 64, 2, 3);

    expect(typesetter($driver)->fit('abc', [$first, $second], breakPoints("\x00\x01\x02"), new BreakValues(1, 2), 15.0))->toBe([2, 3]);
})->with('typesetters');

it('leaves out of a line\'s width the spaces, tabs and line ends that hang at its end', function (string $driver, string $text, string $breaks, array $ends): void {
    // Each byte is one glyph 10 wide, its cluster the byte. Counting its spaces, "ab cd " would be 60 and not fit in
    // 55; without them it is 50. U+2028 is three bytes here, each 10 wide, and all three hang.
    $run = new RecordShapedRun(array_map(static fn (int $b): array => [1, $b, 640, 0, 0, 0], range(0, strlen($text) - 1)), 64, 0, strlen($text));

    expect(typesetter($driver)->fit($text, [$run], breakPoints($breaks), new BreakValues(1, 2), 55.0))->toBe($ends);
})->with('typesetters')->with([
    'a space hangs' => ['ab cd ef', "\x00\x00\x01\x00\x00\x01\x00\x00", [6, 8]],
    'two spaces hang' => ['ab cd  ef', "\x00\x00\x01\x00\x00\x00\x01\x00\x00", [7, 9]],
    'a tab hangs' => ["ab cd\tef", "\x00\x00\x01\x00\x00\x01\x00\x00", [6, 8]],
    'a letter does not' => ['ab cdxef', "\x00\x00\x01\x00\x00\x01\x00\x00", [3, 8]],
    'the last line, past the width but for its space' => ['ab cd ', "\x00\x00\x01\x00\x00\x00", [6]],
    'a line separator hangs' => ["ab cd\u{2028}", "\x00\x00\x01\x00\x00\x00\x00\x00", [8]],
    // Where a line must end past the width, it ends first at the place it may before: "ab cdefgh" is 90, "ab" 20.
    'past the width where it must' => ["ab cdefgh\n", "\x00\x00\x01\x00\x00\x00\x00\x00\x00\x02", [3, 10]],
    'a line feed hangs' => ["ab cd\n", "\x00\x00\x01\x00\x00\x02", [6]],
]);

it('answers the glyphs it keeps no outline for, each once, until each is kept', function (string $driver): void {
    $typesetter = typesetter($driver);
    $face = squareFace();
    $run = $typesetter->place(new RecordShapedRun([[5, 0, 640, 0, 0, 0], [6, 1, 640, 0, 0, 0], [5, 2, 640, 0, 0, 0]], 64, 0, 3), 0, 3, $face, 10.0, 0.0, 0.0);

    expect($typesetter->lacking($run, null))->toBe([5, 6]);

    $typesetter->keepOutline($face, 5, squareOutline());

    expect($typesetter->lacking($run, null))->toBe([6])
        ->and($typesetter->lacking($typesetter->place(threeGlyphs(), 0, 3, squareFace(), 10.0, 0.0, 0.0), null))->toBe([5, 0, 6]);
})->with('typesetters');

it('keeps a copy of a lent outline, so the face may write over it', function (string $driver): void {
    $typesetter = typesetter($driver);
    $face = squareFace();
    $lent = squareOutline();
    $typesetter->keepOutline($face, 5, $lent);
    // The first point's x, 100, written over with 0 as the face loads its next glyph.
    writeByte($lent->xy, 0);

    expect($typesetter->ink($typesetter->place(threeGlyphs(), 0, 1, $face, 10.0, 1.0, 8.0)))->toBe([2.0, 0.0, 10.0, 8.0]);
})->with('typesetters');

it('answers the box round the ink of every kept glyph', function (string $driver): void {
    $typesetter = typesetter($driver);
    $face = squareFace();
    $typesetter->keepOutline($face, 5, squareOutline());
    $typesetter->keepOutline($face, 6, squareOutline());
    $run = $typesetter->place(threeGlyphs(), 0, 3, $face, 10.0, 1.0, 8.0);

    // At 10 the square is 1 to 9 across and 0 to 8 up: glyph 5 at (1, 8) is 2 to 10 and 0 to 8, y down; glyph 6 at
    // (21, 7.5) is 22 to 30 and -0.5 to 7.5. Glyph 0 is not kept.
    expect($typesetter->ink($run))->toBe([2.0, -0.5, 30.0, 8.0])
        ->and($run->box())->toBe([2.0, -0.5, 30.0, 8.0])
        ->and($typesetter->ink($typesetter->place(threeGlyphs(), 1, 2, $face, 10.0, 0.0, 0.0)))->toBeNull();
})->with('typesetters');

it('draws the kept outlines filled by a rule as one path, scaled and moved to each glyph', function (string $driver): void {
    $typesetter = typesetter($driver);
    $face = squareFace();
    $typesetter->keepOutline($face, 5, squareOutline());
    $typesetter->keepOutline($face, 6, squareOutline());
    $path = $typesetter->outline($typesetter->place(threeGlyphs(), 0, 3, $face, 10.0, 1.0, 8.0), FillRule::NON_ZERO);

    // M L L L Z for each square: glyph 5's from (2, 8), glyph 6's from (22, 7.5), y down.
    expect([$path->segments, $path->count])->toBe([10, 16])
        ->and([chr(valueAt($path->kinds, 'uint8_t')), chr(valueAt($path->kinds + 4, 'uint8_t')), chr(valueAt($path->kinds + 5, 'uint8_t'))])->toBe(['M', 'Z', 'M'])
        ->and([valueAt($path->numbers, 'double'), valueAt($path->numbers + 8, 'double'), valueAt($path->numbers + 24, 'double')])->toBe([2.0, 8.0, 8.0])
        ->and([valueAt($path->numbers + 64, 'double'), valueAt($path->numbers + 72, 'double')])->toBe([22.0, 7.5])
        ->and($typesetter->outline($typesetter->place(threeGlyphs(), 0, 3, $face, 10.0, 1.0, 8.0), FillRule::EVEN_ODD))->toBeNull();
})->with('typesetters');

it('lays a run\'s coverage from its kept outlines, each glyph on a quarter of a pixel along the line', function (string $driver): void {
    $typesetter = typesetter($driver);
    $face = squareFace();
    $typesetter->keepOutline($face, 5, squareOutline());
    $typesetter->keepOutline($face, 6, squareOutline());
    $run = $typesetter->place(threeGlyphs(), 0, 3, $face, 10.0, 1.0, 8.0);
    $mask = $typesetter->mask($run, 1.0, MaskDepth::ONE_BYTE);

    // Glyph 5 at (1, 8): phase 0, its 8 by 8 from (2, 0). Glyph 6 at (21, 7.5): its row is floor(8) = 8, so it lies
    // from (22, 0). The image runs from 2 to 30 across and 0 to 8 down.
    expect(maskBox($mask))->toBe([2, 0, 28, 8])
        ->and([pixelAt($mask, 0, 0), pixelAt($mask, 7, 7), pixelAt($mask, 8, 0), pixelAt($mask, 19, 4), pixelAt($mask, 20, 0), pixelAt($mask, 27, 7)])
        ->toBe([255, 255, 0, 0, 255, 255])
        ->and($typesetter->mask($run, 1.0, MaskDepth::ONE_BYTE)->address)->toBe($mask->address);
})->with('typesetters');

it('lays a glyph a half pixel along the line at phase 2', function (string $driver): void {
    $typesetter = typesetter($driver);
    $face = squareFace();
    $typesetter->keepOutline($face, 5, squareOutline());
    $mask = $typesetter->mask($typesetter->place(threeGlyphs(), 0, 1, $face, 10.0, 1.5, 8.0), 1.0, MaskDepth::FOUR_BYTES);

    // 4 * 1.5 is 6 quarters: pixel 1, phase 2, so the square is 2.5 to 10.5 across.
    expect(maskBox($mask))->toBe([2, 0, 9, 8])
        ->and([$mask->stride, pixelAt($mask, 0, 0), pixelAt($mask, 0, 0, 3), pixelAt($mask, 1, 0), pixelAt($mask, 8, 0)])->toBe([36, 128, 128, 255, 128]);
})->with('typesetters');

it('keeps a face\'s pixels for each size, and lays them on whole pixels', function (string $driver): void {
    $typesetter = typesetter($driver);
    $face = pixelFace();
    $run = $typesetter->place(threeGlyphs(), 0, 3, $face, 10.0, 1.0, 8.0);

    expect($typesetter->lacking($run, 10.0))->toBe([5, 0, 6]);

    $typesetter->keepMask($face, 5, 10.0, $face->mask(5, 10.0));
    $typesetter->keepMask($face, 6, 10.0, $face->mask(6, 10.0));
    $mask = $typesetter->mask($run, 1.0, MaskDepth::ONE_BYTE);

    // Glyph 5 at (1, 8) is 1 to 3 across and 7 to 8 down; glyph 6 at (21, 7.5) is 21 to 23 and 6.5 to 7.5, its
    // pixels laid from floor(8) = 8.
    expect($typesetter->lacking($run, 10.0))->toBe([0])
        ->and($typesetter->lacking($run, 12.0))->toBe([5, 0, 6])
        ->and($typesetter->ink($run))->toBe([1.0, 6.5, 23.0, 8.0])
        ->and($typesetter->outline($run, FillRule::NON_ZERO))->toBeNull()
        ->and(maskBox($mask))->toBe([1, 7, 22, 1])
        ->and([pixelAt($mask, 0, 0), pixelAt($mask, 1, 0), pixelAt($mask, 2, 0), pixelAt($mask, 20, 0), pixelAt($mask, 21, 0)])->toBe([255, 136, 0, 255, 136]);
})->with('typesetters');

it('keeps a run\'s coverage from a face\'s pixels once those pixels are kept, asking the face for nothing', function (string $driver): void {
    $typesetter = typesetter($driver);
    $face = pixelFace();
    $typesetter->keepMask($face, 5, 10.0, $face->mask(5, 10.0));
    $asked = count($face->asked);
    $run = $typesetter->place(threeGlyphs(), 0, 1, $face, 10.0, 0.0, 1.0);

    // At 2, font pixels 0 to 2 are device 0 to 4, and row -1 is -2 to 0 from the origin's row, 2.
    expect(maskBox($run->mask(2.0, MaskDepth::ONE_BYTE)))->toBe([0, 0, 4, 2])
        ->and(count($face->asked))->toBe($asked);
})->with('typesetters');

it('answers a run\'s mask at a new scale from a face\'s kept pixels when all its coverage has gone out, asking the face for nothing', function (string $driver): void {
    if ($driver === 'c' && ! extension_loaded('letters')) {
        test()->markTestSkipped('The letters extension is not loaded.');
    }
    topside(['typography' => ['typesetter' => $driver, 'rasterizer' => $driver, 'masks' => 0]]);
    $typesetter = app('typography.typesetters')->driver();
    $face = pixelFace();
    $run = $typesetter->place(threeGlyphs(), 0, 1, $face, 10.0, 0.0, 1.0);
    $typesetter->keepMask($face, 5, 10.0, $face->mask(5, 10.0));
    $asked = count($face->asked);
    $once = $run->mask(1.0, MaskDepth::ONE_BYTE);
    $boxOnce = maskBox($once);
    $pixelsOnce = [pixelAt($once, 0, 0), pixelAt($once, 1, 0)];

    // Under a bound of 0 bytes nothing made is kept. At 3, font pixels 0 to 2 are device 0 to 6, and row -1 is -3 to 0
    // from the origin's row, 3; the values 15 and 8 of 15 are 255 and (8 * 255 + 7) / 15 = 136.
    $tripled = $run->mask(3.0, MaskDepth::ONE_BYTE);

    expect($boxOnce)->toBe([0, 0, 2, 1])
        ->and($pixelsOnce)->toBe([255, 136])
        ->and(maskBox($tripled))->toBe([0, 0, 6, 3])
        ->and([pixelAt($tripled, 0, 0), pixelAt($tripled, 2, 2), pixelAt($tripled, 3, 0), pixelAt($tripled, 5, 2)])->toBe([255, 255, 136, 136])
        ->and(maskBox($run->mask(1.0, MaskDepth::ONE_BYTE)))->toBe([0, 0, 2, 1])
        ->and(count($face->asked))->toBe($asked);
})->with('typesetters');

it('refuses to keep an outline of a face with no outlines, and pixels of a face with outlines', function (string $driver): void {
    $typesetter = typesetter($driver);

    expect(fn () => $typesetter->keepOutline(pixelFace(), 5, squareOutline()))->toThrow(TypographyException::class)
        ->and(fn () => $typesetter->keepMask(squareFace(), 5, 10.0, lentPixels("\x0f", 1, 0, 0, 15)))->toThrow(TypographyException::class);
})->with('typesetters');
