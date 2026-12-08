<?php

declare(strict_types=1);

use Surface\Contracts\Toolkits\Styling\TextAlignment;
use Surface\Contracts\Typography\CaretAffinity;
use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Breakers\LineBreakerDriver;
use Surface\Typography\Caret;
use Surface\Typography\Font;
use Surface\Typography\TextPosition;
use Surface\Typography\TypesetText;
use Surface\Typography\Typography;

/*
| Where a typeset text's characters are, with the c and the php typesetter and text orderer over the fakes of
| paragraphApp(). Every number is worked by hand: a glyph of 'Sans' advances 10, whatever its size, and a line of it at 16
| is 16 tall. A Hebrew letter is two bytes.
*/

dataset('typesetters', ['php', 'c']);

/** @return array{int, string} */
function placeOf(TextPosition $position): array
{
    return [$position->offset, $position->affinity->value];
}

/** @return array{float, float} */
function spotOf(Caret $caret): array
{
    return [$caret->x, $caret->top];
}

/** A catalog whose 'Sans' has ASCII, Hebrew and the acute accent. @return array<string, array{FontSource, list<array{int, int}>, FontRequest}> */
function pointsCatalog(): array
{
    return ['Sans' => [new FontSource('/fonts/points.otf'), [[0x20, 0x7E], [0x0301, 0x0301], [0x05D0, 0x05EA]], new FontRequest(['Sans'])]];
}

it('draws a caret before each character and after the last, as tall as its line', function (string $driver): void {
    paragraphApp($driver);
    $text = Typography::set('abc', sans());

    expect(array_map(static fn (int $at): float => $text->caret($at)->x, [0, 1, 2, 3]))->toBe([0.0, 10.0, 20.0, 30.0])
        ->and([$text->caret(1)->top, $text->caret(1)->height, $text->caret(1)->direction])->toBe([0.0, 16.0, TextDirection::LEFT_TO_RIGHT]);
})->with('typesetters');

it('answers the nearest place to a point, and whether the point was inside', function (string $driver, float $x, float $y, array $place, bool $inside): void {
    paragraphApp($driver);
    $position = Typography::set('ab', sans())->position($x, $y);

    expect(placeOf($position))->toBe($place)
        ->and($position->inside)->toBe($inside);
})->with('typesetters')->with([
    'a character\'s first half' => [12.0, 8.0, [1, 'downstream'], true],
    'its second half' => [18.0, 8.0, [2, 'upstream'], true],
    'its middle' => [5.0, 8.0, [0, 'downstream'], true],
    'left of the text' => [-5.0, 8.0, [0, 'downstream'], false],
    'right of it' => [50.0, 8.0, [2, 'upstream'], false],
    'above it' => [12.0, -3.0, [1, 'downstream'], false],
    'below it' => [12.0, 99.0, [1, 'downstream'], false],
]);

it('shares a ligature\'s width equally among its letters', function (string $driver): void {
    paragraphApp($driver, ligatures: ['fi']);
    $text = Typography::set('fix', sans());

    expect(array_map(static fn (float $x): array => placeOf($text->position($x, 8.0)), [2.0, 7.0, 12.0, 17.0]))
        ->toBe([[0, 'downstream'], [1, 'upstream'], [1, 'downstream'], [2, 'upstream']])
        ->and($text->caret(1)->x)->toBe(10.0);
})->with('typesetters');

it('never stands between a letter and its accent', function (string $driver): void {
    paragraphApp($driver, pointsCatalog());
    // "e" is byte 0 and its accent bytes 1 and 2, a cluster of its own here: 20 wide together.
    $text = Typography::set("e\u{301}a", sans());

    expect(array_map(static fn (float $x): array => placeOf($text->position($x, 8.0)), [8.0, 13.0]))->toBe([[0, 'downstream'], [3, 'upstream']])
        ->and(array_map(static fn (int $at): float => $text->caret($at)->x, [0, 1, 2, 3]))->toBe([0.0, 0.0, 0.0, 20.0])
        ->and([$text->stopAfter(0), $text->stopBefore(3), $text->stopAfter(1), $text->stopBefore(4)])->toBe([3, 0, 3, 3])
        ->and($text->boxes(1, 4))->toBe([[0.0, 0.0, 30.0, 16.0]]);
})->with('typesetters');

it('answers a stop outside a character its paints cut', function (string $driver): void {
    paragraphApp($driver, pointsCatalog());
    $text = Typography::setStyled(Typography::styled(sans())->add("e\u{301}a")->style(1, 3, paint: new Color(1.0, 0.0, 0.0)));

    expect(count($text->lines[0]->placed))->toBe(3)
        ->and(array_map(static fn (float $x): array => placeOf($text->position($x, 8.0)), [3.0, 8.0, 12.0, 17.0]))
        ->toBe([[0, 'downstream'], [3, 'upstream'], [0, 'downstream'], [3, 'upstream']]);
})->with('typesetters');

it('reads a right-to-left run from its right', function (string $driver): void {
    paragraphApp($driver, pointsCatalog());
    $text = Typography::set("\u{05D0}\u{05D1}", sans());

    expect(array_map(static fn (int $at): float => $text->caret($at)->x, [0, 2, 4]))->toBe([20.0, 10.0, 0.0])
        ->and($text->caret(0)->direction)->toBe(TextDirection::RIGHT_TO_LEFT)
        ->and(placeOf($text->position(0.0, 8.0)))->toBe([4, 'upstream'])
        ->and(placeOf($text->position(18.0, 8.0)))->toBe([0, 'downstream']);
})->with('typesetters');

it('draws a place where two directions meet in two spots, and covers a range over both with two boxes', function (string $driver): void {
    paragraphApp($driver, pointsCatalog());
    // "ab" is 0 to 20; the two letters after it are right to left, 20 to 40.
    $text = Typography::set("ab\u{05D0}\u{05D1}", sans());

    expect($text->caret(2, CaretAffinity::UPSTREAM)->x)->toBe(20.0)
        ->and($text->caret(2, CaretAffinity::DOWNSTREAM)->x)->toBe(40.0)
        ->and($text->boxes(1, 4))->toBe([[10.0, 0.0, 20.0, 16.0], [30.0, 0.0, 40.0, 16.0]])
        ->and($text->boxes(0, 6))->toBe([[0.0, 0.0, 40.0, 16.0]]);
})->with('typesetters');

it('draws the place a line wrapped at on either line, and covers its hanging space', function (string $driver): void {
    paragraphApp($driver);
    $text = Typography::set('aa bb', sans(), width: 35.0);

    expect(spotOf($text->caret(3, CaretAffinity::UPSTREAM)))->toBe([30.0, 0.0])
        ->and(spotOf($text->caret(3, CaretAffinity::DOWNSTREAM)))->toBe([0.0, 16.0])
        ->and($text->boxes(0, 5))->toBe([[0.0, 0.0, 30.0, 16.0], [0.0, 16.0, 20.0, 32.0]])
        ->and(placeOf($text->stopRight(3, CaretAffinity::UPSTREAM)))->toBe([3, 'downstream'])
        ->and(placeOf($text->stopLeft(3)))->toBe([3, 'upstream']);
})->with('typesetters');

it('puts the place after a line-ending character on the next line, and a click past it before it', function (string $driver): void {
    paragraphApp($driver);
    $text = Typography::set("ab\x0Bcd", sans());

    expect(count($text->lines))->toBe(2)
        ->and(placeOf($text->position(100.0, 8.0)))->toBe([2, 'downstream'])
        ->and(spotOf($text->caret(3, CaretAffinity::UPSTREAM)))->toBe([0.0, 16.0])
        ->and(spotOf($text->caret(3, CaretAffinity::DOWNSTREAM)))->toBe([0.0, 16.0])
        ->and(placeOf($text->stopRight(2)))->toBe([3, 'downstream'])
        ->and(placeOf($text->stopLeft(3)))->toBe([2, 'upstream']);
})->with('typesetters');

it('answers the first byte of a line with no characters, its caret at the line\'s left', function (string $driver, TextAlignment $alignment, float $x): void {
    paragraphApp($driver);
    $text = Typography::set("a\n\nb", sans(), width: 100.0, alignment: $alignment);

    expect(spotOf($text->caret(2)))->toBe([$x, 16.0])
        ->and(placeOf($text->position(3.0, 20.0)))->toBe([2, 'downstream'])
        ->and(placeOf($text->stopRight(1, CaretAffinity::UPSTREAM)))->toBe([2, 'downstream'])
        ->and(placeOf($text->stopRight(2)))->toBe([3, 'downstream'])
        ->and(placeOf($text->stopLeft(2)))->toBe([1, 'upstream'])
        ->and($text->word(2))->toBe([2, 2]);
})->with('typesetters')->with([[TextAlignment::LEFT, 0.0], [TextAlignment::CENTER, 50.0], [TextAlignment::RIGHT, 100.0]]);

it('steps over a separator whole, and takes a place inside one as its paragraph\'s end', function (string $driver): void {
    paragraphApp($driver);
    $text = Typography::set("ab\r\ncd", sans());

    expect(spotOf($text->caret(3)))->toBe([20.0, 0.0])
        ->and([$text->stopAfter(2), $text->stopAfter(3), $text->stopBefore(4), $text->stopBefore(3)])->toBe([4, 4, 2, 1])
        ->and([$text->stopBefore(0), $text->stopAfter(6)])->toBe([0, 6])
        ->and($text->boxes(1, 5))->toBe([[10.0, 0.0, 20.0, 16.0], [0.0, 16.0, 10.0, 32.0]])
        ->and(placeOf($text->stopRight(2)))->toBe([4, 'downstream'])
        ->and(placeOf($text->stopLeft(4)))->toBe([2, 'upstream']);
})->with('typesetters');

it('covers a range with a box of each line\'s height, and no bytes with none', function (string $driver): void {
    paragraphApp($driver);
    $text = Typography::setStyled(Typography::styled(sans())->add('a')->add('b', sans(32.0)));

    expect($text->boxes(0, 1))->toBe([[0.0, 0.0, 10.0, 32.0]])
        ->and($text->boxes(0, 2))->toBe([[0.0, 0.0, 20.0, 32.0]])
        ->and($text->boxes(1, 1))->toBe([]);
})->with('typesetters');

it('gives a run of no width no point and no box', function (string $driver): void {
    $flat = new FontRequest(['Flat']);
    paragraphApp($driver, pointsCatalog() + ['Flat' => [new FontSource('/fonts/flat.otf'), [[0x20, 0x7E]], $flat]]);
    $text = Typography::setStyled(Typography::styled(sans())->add('ab')->add('x', new Font($flat, 16.0)));

    expect(placeOf($text->position(50.0, 8.0)))->toBe([2, 'upstream'])
        ->and($text->boxes(2, 3))->toBe([])
        ->and($text->boxes(1, 3))->toBe([[10.0, 0.0, 20.0, 16.0]]);
})->with('typesetters');

it('moves from after a line-ending character that ends the text to before it', function (string $driver): void {
    paragraphApp($driver);
    $text = Typography::set("ab\x0B", sans());

    expect(placeOf($text->stopLeft(3)))->toBe([2, 'downstream'])
        ->and(placeOf($text->stopRight(3)))->toBe([3, 'downstream']);
})->with('typesetters');

it('steps out of a paragraph from inside its first character', function (string $driver): void {
    paragraphApp($driver, pointsCatalog());
    // The second paragraph's "e" is byte 2, its accent bytes 3 and 4: a place at 3 is taken as 2.
    $text = Typography::set("a\ne\u{301}", sans());

    expect([$text->stopBefore(3), $text->stopAfter(3)])->toBe([1, 5]);
})->with('typesetters');

it('moves right and left on the screen, whatever the direction of the text', function (string $driver): void {
    paragraphApp($driver, pointsCatalog());
    // "ab" left to right, 0 to 20; two letters right to left, 20 to 40; "cd" left to right, 40 to 60.
    $text = Typography::set("ab\u{05D0}\u{05D1}cd", sans());
    $walk = static function (TextPosition $at, string $call) use ($text): array {
        $places = $xs = [];
        for ($i = 0; $i < 7; $i++) {
            $at = $text->{$call}($at->offset, $at->affinity);
            $places[] = placeOf($at);
            $xs[] = $text->caret($at->offset, $at->affinity)->x;
        }

        return [$places, $xs];
    };

    expect($walk(new TextPosition(0, CaretAffinity::DOWNSTREAM, true), 'stopRight'))->toBe([
        [[1, 'upstream'], [2, 'upstream'], [4, 'downstream'], [2, 'downstream'], [7, 'upstream'], [8, 'upstream'], [8, 'upstream']],
        [10.0, 20.0, 30.0, 40.0, 50.0, 60.0, 60.0],
    ])->and($walk(new TextPosition(8, CaretAffinity::UPSTREAM, true), 'stopLeft'))->toBe([
        [[7, 'downstream'], [6, 'downstream'], [4, 'upstream'], [6, 'upstream'], [1, 'downstream'], [0, 'downstream'], [0, 'downstream']],
        [50.0, 40.0, 30.0, 20.0, 10.0, 0.0, 0.0],
    ]);
})->with('typesetters');

it('moves off the right of a right-to-left paragraph\'s line to the line before', function (string $driver): void {
    paragraphApp($driver, pointsCatalog());
    // Two letters and a space, bytes 0 to 5, then two letters, bytes 5 to 9.
    $text = Typography::set("\u{05D0}\u{05D1} \u{05D2}\u{05D3}", sans(), width: 35.0, direction: TextDirection::RIGHT_TO_LEFT);

    expect(count($text->lines))->toBe(2)
        ->and(placeOf($text->stopRight(5)))->toBe([5, 'upstream'])
        ->and(placeOf($text->stopLeft(5, CaretAffinity::UPSTREAM)))->toBe([5, 'downstream'])
        ->and(placeOf($text->stopRight(0)))->toBe([0, 'downstream']);
})->with('typesetters');

it('answers the word a place is in, and the boundaries on each side of it', function (string $driver): void {
    paragraphApp($driver);
    // "ab" is bytes 0 to 2, two spaces 2 to 4, "cd" 4 to 6, the separator byte 6, "ef" 7 to 9.
    $text = Typography::set("ab  cd\nef", sans());

    expect(array_map($text->word(...), [0, 1, 2, 3, 4, 6, 7, 9]))->toBe([[0, 2], [0, 2], [2, 4], [2, 4], [4, 6], [4, 6], [7, 9], [7, 9]])
        ->and(array_map($text->wordAfter(...), [0, 2, 3, 6, 9]))->toBe([2, 4, 4, 7, 9])
        ->and(array_map($text->wordBefore(...), [9, 7, 5, 4, 0]))->toBe([7, 6, 4, 2, 0])
        ->and(Typography::set('', sans())->word(0))->toBe([0, 0]);
})->with('typesetters');

it('draws the place at a point where a caret was drawn at the same spot', function (string $driver): void {
    paragraphApp($driver, pointsCatalog(), ligatures: ['fi']);
    $string = "fi \u{05D0}\u{05D1} ab fi\u{05D2}\ncd";
    $text = Typography::setStyled(Typography::styled(sans())->add($string)->style(1, 9, sans(20.0)), width: 65.0);
    $spots = [];
    $found = [];

    for ($at = 0; $at < strlen($string); $at = $text->stopAfter($at)) {
        foreach (CaretAffinity::cases() as $affinity) {
            $caret = $text->caret($at, $affinity);
            $place = $text->position($caret->x, $caret->top + 1.0);
            $spots[] = spotOf($caret);
            $found[] = spotOf($text->caret($place->offset, $place->affinity));
        }
    }

    expect(count($text->lines))->toBeGreaterThan(2)
        ->and($found)->toBe($spots);
})->with('typesetters');

it('finds a paragraph\'s stops and words once, when they are first asked for', function (string $driver): void {
    paragraphApp($driver);
    $breaker = app('typography.breakers')->driver()->breaker();
    $wide = Typography::set('aa bb', sans());
    $narrow = Typography::set('aa bb', sans(), width: 35.0);

    expect($breaker->asked)->toBe([]);
    $wide->caret(1);
    $narrow->caret(1);
    $wide->position(1.0, 1.0);
    expect($breaker->asked)->toBe([['stops', 'aa bb']]);
    $wide->word(1);
    $narrow->wordAfter(1);
    expect($breaker->asked)->toBe([['stops', 'aa bb'], ['words', 'aa bb']]);
})->with('typesetters');

/** Every call, each of a place 1 or a point. @return array<string, array{Closure(TypesetText): mixed}> */
function everyQuestion(): array
{
    return [
        'position' => [static fn (TypesetText $t) => $t->position(1.0, 1.0)],
        'caret' => [static fn (TypesetText $t) => $t->caret(1)],
        'boxes' => [static fn (TypesetText $t) => $t->boxes(0, 1)],
        'stopBefore' => [static fn (TypesetText $t) => $t->stopBefore(1)],
        'stopAfter' => [static fn (TypesetText $t) => $t->stopAfter(1)],
        'stopLeft' => [static fn (TypesetText $t) => $t->stopLeft(1)],
        'stopRight' => [static fn (TypesetText $t) => $t->stopRight(1)],
        'word' => [static fn (TypesetText $t) => $t->word(1)],
        'wordBefore' => [static fn (TypesetText $t) => $t->wordBefore(1)],
        'wordAfter' => [static fn (TypesetText $t) => $t->wordAfter(1)],
    ];
}

it('refuses every question of a text no setter made', function (Closure $ask): void {
    expect(fn () => $ask(new TypesetText([], 0.0, 0.0)))->toThrow(TypographyException::class, 'when a text setter made it');
})->with(everyQuestion());

it('refuses every question over a line breaker that finds no caret stops, and breaks lines with it', function (Closure $ask): void {
    paragraphApp('php');
    $plain = new class implements LineBreaker
    {
        public function breaks(string $text, string $language, BreakMemory $into): BreakValues
        {
            return new BreakValues(1, 2);
        }
    };
    app('typography.breakers')->extend('space', fn () => new class($plain) extends LineBreakerDriver
    {
        public function __construct(private readonly LineBreaker $plain) {}

        public function driver(): string
        {
            return 'space';
        }

        public function breaker(): LineBreaker
        {
            return $this->plain;
        }
    });
    $text = Typography::set('ab', sans());

    expect(count($text->lines))->toBe(1)
        ->and(fn () => $ask($text))->toThrow(TypographyException::class, 'finds no caret stops or words.');
})->with(everyQuestion());

it('refuses a place, a range or a point that is not one', function (): void {
    paragraphApp('php');
    $text = Typography::set('ab', sans());

    foreach (['caret', 'stopBefore', 'stopAfter', 'stopLeft', 'stopRight', 'word', 'wordBefore', 'wordAfter'] as $call) {
        expect(fn () => $text->{$call}(-1))->toThrow(TypographyException::class, 'Byte -1 is not within 0 and the text\'s length, 2.')
            ->and(fn () => $text->{$call}(3))->toThrow(TypographyException::class, 'Byte 3 is not within 0 and the text\'s length, 2.');
    }
    foreach ([[-1, 1], [0, 3], [2, 1]] as [$from, $to]) {
        expect(fn () => $text->boxes($from, $to))->toThrow(TypographyException::class, "Bytes {$from} up to {$to} are not a range of the text's 2 bytes.");
    }
    expect(fn () => $text->position(NAN, 0.0))->toThrow(TypographyException::class, 'A point\'s x is a finite number')
        ->and(fn () => $text->position(0.0, INF))->toThrow(TypographyException::class, 'A point\'s y is a finite number');
});

it('answers over topside\'s own line breakers', function (string $driver): void {
    paragraphApp($driver, pointsCatalog());
    config(['typography.breaker' => $driver]);
    $text = Typography::set("can't e\u{301}", sans());

    expect($text->word(2))->toBe([0, 5])
        ->and($text->wordAfter(5))->toBe(6)
        ->and($text->stopAfter(6))->toBe(9)
        ->and($text->caret(7)->x)->toBe($text->caret(6)->x)
        ->and(count($text->boxes(0, 5)))->toBe(1);
})->with('typesetters');
