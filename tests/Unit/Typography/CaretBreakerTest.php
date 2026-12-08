<?php

declare(strict_types=1);

use Surface\Contracts\Typography\CaretBreaker;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;

/*
| Topside's own caret stops and word boundaries: the grapheme cluster and word test files Unicode publishes for 17.0.0,
| kept in tools/unicode/17.0.0; texts worked by hand from the rules of UAX #29; and the refusals. Each call writes one
| byte for each byte of the text into memory the test made, as the typesetter's breakMemory() makes it.
*/

dataset('caret breakers', ['php', 'c']);

/** Which bytes of a text a breaker's call wrote its value after, one for each byte. @return list<bool> */
function endsOf(string $driver, string $call, string $text): array
{
    $into = breakPoints(str_repeat("\x7F", strlen($text)));
    $value = lineBreaker($driver)->{$call}($text, 'en', $into);

    return array_map(static fn (int $byte): bool => $byte === $value, array_values(unpack('C*', bytesAt($into->address, $into->length)) ?: []));
}

it('answers each case of Unicode\'s test file for 17.0.0', function (string $driver, string $call, string $file, int $count): void {
    $handle = gzopen(dirname(__DIR__, 3)."/tools/unicode/17.0.0/{$file}.txt.gz", 'rb');
    $cases = 0;
    $wrong = [];
    while (($line = gzgets($handle)) !== false) {
        $data = trim(explode('#', $line, 2)[0]);
        if ($data === '') {
            continue;
        }
        $fields = preg_split('/\s+/', $data);
        $text = '';
        $expected = [];
        for ($i = 1; $i < count($fields); $i += 2) {
            $character = mb_chr(hexdec($fields[$i]), 'UTF-8');
            $text .= $character;
            array_push($expected, ...array_fill(0, strlen($character) - 1, false));
            $expected[] = $fields[$i + 1] === '÷';
        }
        $cases++;
        if (endsOf($driver, $call, $text) !== $expected) {
            $wrong[] = $data;
        }
    }
    gzclose($handle);

    expect($cases)->toBe($count)
        ->and(array_slice($wrong, 0, 5))->toBe([]);
})->with('caret breakers')->with([
    'grapheme clusters' => ['stops', 'GraphemeBreakTest', 766],
    'words' => ['words', 'WordBreakTest', 1944],
]);

it('stands a caret after a letter and its accent, and ends a word after it and after the spaces that follow', function (string $driver): void {
    expect(lineBreaker($driver))->toBeInstanceOf(CaretBreaker::class)
        ->and(endsOf($driver, 'stops', "e\u{301}a"))->toBe([false, false, true, true])
        ->and(endsOf($driver, 'words', 'a  b'))->toBe([true, false, true, true]);
})->with('caret breakers');

it('refuses what breaks() refuses, in the same words', function (string $driver, string $call): void {
    $breaker = lineBreaker($driver);

    expect(fn () => $breaker->{$call}("a\xFFb", 'en', breakPoints('xxx')))->toThrow(TypographyException::class, 'A text to break is UTF-8.')
        ->and(fn () => $breaker->{$call}('abc', 'en', breakPoints('xx')))->toThrow(TypographyException::class, 'Break memory holds 2 bytes, need 3.')
        ->and(fn () => $breaker->{$call}('abc', 'en', new BreakMemory(0, 3, new stdClass())))->toThrow(TypographyException::class, 'Break memory at address 0 holds no bytes.')
        ->and($breaker->{$call}('', 'en', new BreakMemory(0, 0, new stdClass())))->toBe(1);
})->with('caret breakers')->with(['stops', 'words']);

it('finds one cluster and one word in a long run of marks, letters or joined characters', function (string $driver, string $text): void {
    $once = [...array_fill(0, strlen($text) - 1, false), true];

    expect(endsOf($driver, 'stops', $text) === $once)->toBeTrue()
        ->and(endsOf($driver, 'words', $text) === $once)->toBeTrue();
})->with('caret breakers')->with([
    'accents' => ['e'.str_repeat("\u{301}", 20000)],
    'joined pictographs' => [str_repeat("\u{1F469}\u{200D}", 10000)."\u{1F469}"],
    'conjunct consonants' => [str_repeat("\u{915}\u{94D}", 10000)."\u{915}"],
]);
