<?php

declare(strict_types=1);

use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Surface\Typography\Breakers\CLineBreakerDriver;
use Surface\Typography\Breakers\LineBreakerLibraryManager;
use Surface\Typography\Breakers\PHPLineBreakerDriver;

/*
| Topside's own line breakers, the same cases for the c and the php driver: the line breaking test file Unicode
| publishes for 17.0.0, the version their tables were made from, kept in tools/unicode/17.0.0; texts worked by hand
| from the rules of UAX #14; and the refusals. Each writes one byte for each byte of the text into memory the test
| made, as the typesetter's breakMemory() makes it.
*/

dataset('line breakers', ['php', 'c']);

/** What a breaker wrote for a text, as 'none', 'may' and 'must', one for each byte. */
function breaksOf(string $driver, string $text, string $language = 'en'): array
{
    $into = breakPoints(str_repeat("\x7F", strlen($text)));
    $values = lineBreaker($driver)->breaks($text, $language, $into);

    return array_map(
        static fn (int $byte): string => match ($byte) { $values->may => 'may', $values->must => 'must', default => 'none' },
        array_values(unpack('C*', bytesAt($into->address, $into->length)) ?: []),
    );
}

it('is the c and the php driver by name, and config/typography.php names auto, the c one where the letters extension is loaded', function (): void {
    expect(app('typography.breakers'))->toBeInstanceOf(LineBreakerLibraryManager::class)
        ->and(config('typography.breaker'))->toBe('auto')
        ->and(app('typography.breakers')->driver('php'))->toBeInstanceOf(PHPLineBreakerDriver::class)
        ->and(app('typography.breakers')->driver())->toBeInstanceOf(extension_loaded('letters') ? CLineBreakerDriver::class : PHPLineBreakerDriver::class);
    if (extension_loaded('letters')) {
        expect(app('typography.breakers')->driver('c'))->toBeInstanceOf(CLineBreakerDriver::class);
    }
});

it('answers each case of Unicode\'s line breaking test file for 17.0.0', function (string $driver): void {
    $handle = gzopen(dirname(__DIR__, 3).'/tools/unicode/17.0.0/LineBreakTest.txt.gz', 'rb');
    $cases = 0;
    $wrong = [];
    while (($line = gzgets($handle)) !== false) {
        $data = trim(explode('#', $line, 2)[0]);
        if ($data === '') {
            continue;
        }
        // "× 0023 ÷ 0020 ÷": a code point between two marks, ÷ a break after it and × none.
        $fields = preg_split('/\s+/', $data);
        $text = '';
        $expected = [];
        for ($i = 1; $i < count($fields); $i += 2) {
            $character = mb_chr(hexdec($fields[$i]), 'UTF-8');
            $text .= $character;
            array_push($expected, ...array_fill(0, strlen($character) - 1, false));
            $expected[] = $fields[$i + 1] === '÷';
        }
        $answered = array_map(static fn (string $at): bool => $at !== 'none', breaksOf($driver, $text));
        $cases++;
        if ($answered !== $expected) {
            $wrong[] = $data;
        }
    }
    gzclose($handle);

    expect($cases)->toBe(19338)
        ->and(array_slice($wrong, 0, 5))->toBe([]);
})->with('line breakers');

it('may break after a space and must after a line feed, and never between a carriage return and its line feed', function (string $driver): void {
    // LB7 no break before a space, LB18 a break after it; LB6 none before a line feed, LB5 one after it; LB3 at the end.
    expect(breaksOf($driver, 'a b'))->toBe(['none', 'may', 'must'])
        ->and(breaksOf($driver, "a\nb"))->toBe(['none', 'must', 'must'])
        ->and(breaksOf($driver, "a\r\nb"))->toBe(['none', 'none', 'must', 'must']);
})->with('line breakers');

it('writes a break at the last byte of a character, and none at its others', function (string $driver): void {
    // U+65E5 and U+672C are ID, three bytes each: LB31 breaks between them, LB3 after the last.
    expect(breaksOf($driver, "\u{65E5}\u{672C}"))->toBe(['none', 'none', 'may', 'none', 'none', 'must'])
        ->and(breaksOf($driver, "\u{E9}"))->toBe(['none', 'must']);
})->with('line breakers');

it('keeps a number together and breaks after a hyphen before a letter', function (string $driver): void {
    // NU IS NU: LB15d none before the stop, LB25 none after it. AL HY AL: LB21 none before the hyphen, LB31 after it.
    expect(breaksOf($driver, '1.5'))->toBe(['none', 'none', 'must'])
        ->and(breaksOf($driver, 'a-b'))->toBe(['none', 'may', 'must']);
})->with('line breakers');

it('answers the same breaks whatever the language, with no tailoring', function (string $driver): void {
    $text = "\u{65E5}\u{672C} \u{300C}a\u{300D}";

    expect(breaksOf($driver, $text, 'ja'))->toBe(breaksOf($driver, $text, 'en'));
})->with('line breakers');

it('answers its byte values for may and must, and writes nothing for no text', function (string $driver): void {
    $into = breakPoints("\x7F");

    $values = lineBreaker($driver)->breaks('', 'en', $into);

    expect($values)->toBeInstanceOf(BreakValues::class)
        ->and([$values->may, $values->must])->toBe([1, 2])
        ->and(bytesAt($into->address, 1))->toBe("\x7F");
})->with('line breakers');

it('refuses a text that is not UTF-8, and memory shorter than the text', function (string $driver): void {
    $breaker = lineBreaker($driver);

    expect(fn () => $breaker->breaks("a\xFFb", 'en', breakPoints('xxx')))
        ->toThrow(TypographyException::class, 'A text to break is UTF-8.')
        ->and(fn () => $breaker->breaks('abc', 'en', breakPoints('xx')))
        ->toThrow(TypographyException::class, 'Break memory holds 2 bytes, need 3.');
})->with('line breakers');

it('refuses memory at address 0 for a text, and takes it for no text', function (string $driver): void {
    $breaker = lineBreaker($driver);
    $nowhere = new BreakMemory(0, 3, new stdClass());

    expect(fn () => $breaker->breaks('abc', 'en', $nowhere))
        ->toThrow(TypographyException::class, 'Break memory at address 0 holds no bytes.')
        ->and($breaker->breaks('', 'en', new BreakMemory(0, 0, new stdClass())))->toBeInstanceOf(BreakValues::class);
})->with('line breakers');
