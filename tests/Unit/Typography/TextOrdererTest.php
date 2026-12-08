<?php

declare(strict_types=1);

use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\Typography\Orderers\CTextOrdererDriver;
use Surface\Typography\Orderers\PHPTextOrdererDriver;
use Surface\Typography\Orderers\TextOrdererLibraryManager;

/*
| Topside's own text orderers, the same cases for the c and the php driver: the two conformance files Unicode
| publishes for UAX #9 at 17.0.0, the version their tables were made from, kept in tools/unicode/17.0.0, every case
| with a paragraph direction given, each kept character's direction and the order they are drawn in; then
| paragraphs, lines and script runs worked by hand from the rules, and the refusals.
*/

dataset('text orderers', ['php', 'c']);

const LTR = TextDirection::LEFT_TO_RIGHT;
const RTL = TextDirection::RIGHT_TO_LEFT;

/** A representative character of each Bidi_Class, for BidiTest.txt's sequences of classes. */
const ORDERER_CHARACTERS = [
    'L' => 0x61, 'R' => 0x5D0, 'AL' => 0x627, 'EN' => 0x31, 'ES' => 0x2B, 'ET' => 0x24, 'AN' => 0x660, 'CS' => 0x2C,
    'NSM' => 0x300, 'BN' => 0xAD, 'B' => 0x2029, 'S' => 0x09, 'WS' => 0x20, 'ON' => 0x21, 'LRE' => 0x202A,
    'LRO' => 0x202D, 'RLE' => 0x202B, 'RLO' => 0x202E, 'PDF' => 0x202C, 'LRI' => 0x2066, 'RLI' => 0x2067,
    'FSI' => 0x2068, 'PDI' => 0x2069,
];

/**
 * Where one case of a conformance file differs from the line a driver orders over the whole text: the direction of
 * each character the file does not mark x, and the order they are drawn in. Null when it does not.
 *
 * @param list<int>    $cps
 * @param list<string> $levels
 * @param list<int>    $order
 */
function orderedDiffers(string $driver, array $cps, TextDirection $paragraph, array $levels, array $order): ?string
{
    $text = '';
    $starts = [];
    foreach ($cps as $cp) {
        $starts[] = strlen($text);
        $text .= mb_chr($cp, 'UTF-8');
    }
    $drawn = [];
    foreach (textOrderer($driver)->order($text, $paragraph)->line(0, strlen($text)) as [$from, $to, $direction]) {
        $run = array_keys(array_filter($starts, static fn (int $start): bool => $start >= $from && $start < $to));
        foreach ($direction === RTL ? array_reverse($run) : $run as $i) {
            if ($levels[$i] === 'x') {
                continue;
            }
            if ((((int) $levels[$i] & 1) === 1) !== ($direction === RTL)) {
                return "character {$i}: level {$levels[$i]}, drawn {$direction->value}";
            }
            $drawn[] = $i;
        }
    }

    return $drawn === $order ? null : 'drawn '.implode(' ', $drawn).', expected '.implode(' ', $order);
}

it('is the c and the php driver by name, and config/typography.php names auto, the c one where the letters extension is loaded', function (): void {
    expect(app('typography.orderers'))->toBeInstanceOf(TextOrdererLibraryManager::class)
        ->and(config('typography.orderer'))->toBe('auto')
        ->and(app('typography.orderers')->driver('php'))->toBeInstanceOf(PHPTextOrdererDriver::class)
        ->and(app('typography.orderers')->driver())->toBeInstanceOf(extension_loaded('letters') ? CTextOrdererDriver::class : PHPTextOrdererDriver::class);
    if (extension_loaded('letters')) {
        expect(app('typography.orderers')->driver('c'))->toBeInstanceOf(CTextOrdererDriver::class);
    }
});

it('orders each case of BidiTest.txt with a paragraph direction given as the file does', function (string $driver): void {
    $file = gzopen(dirname(__DIR__, 3).'/tools/unicode/17.0.0/BidiTest.txt.gz', 'rb');
    $cases = 0;
    $failures = [];
    $levels = $order = [];
    for ($number = 1; ($line = gzgets($file)) !== false; $number++) {
        $data = trim(explode('#', $line, 2)[0]);
        if (str_starts_with($data, '@Levels:')) {
            $levels = preg_split('/\s+/', trim(substr($data, 8)), -1, PREG_SPLIT_NO_EMPTY);
        } elseif (str_starts_with($data, '@Reorder:')) {
            $order = array_map('intval', preg_split('/\s+/', trim(substr($data, 9)), -1, PREG_SPLIT_NO_EMPTY));
        } elseif ($data !== '' && $data[0] !== '@') {
            [$classes, $bits] = array_map('trim', explode(';', $data));
            $cps = array_map(static fn (string $class): int => ORDERER_CHARACTERS[$class], preg_split('/\s+/', $classes));
            // 2 is a left-to-right paragraph, 4 a right-to-left one; 1, the direction found from the text, is not asked.
            foreach ([2 => LTR, 4 => RTL] as $bit => $paragraph) {
                if ((hexdec($bits) & $bit) !== 0) {
                    $cases++;
                    $differs = orderedDiffers($driver, $cps, $paragraph, $levels, $order);
                    if (! is_null($differs)) {
                        $failures[] = "line {$number}, {$paragraph->value}: {$differs}";
                    }
                }
            }
        }
    }
    gzclose($file);

    expect($cases)->toBe(513494)
        ->and(array_slice($failures, 0, 5))->toBe([]);
})->with('text orderers');

it('orders each case of BidiCharacterTest.txt with a paragraph direction given as the file does', function (string $driver): void {
    $file = gzopen(dirname(__DIR__, 3).'/tools/unicode/17.0.0/BidiCharacterTest.txt.gz', 'rb');
    $cases = 0;
    $failures = [];
    for ($number = 1; ($line = gzgets($file)) !== false; $number++) {
        $data = trim(explode('#', $line, 2)[0]);
        if ($data === '') {
            continue;
        }
        $fields = array_map('trim', explode(';', $data));
        // 0 is left to right, 1 right to left; 2, the direction found from the text, is not asked.
        if ($fields[1] === '2') {
            continue;
        }
        $cases++;
        $differs = orderedDiffers(
            $driver,
            array_map('hexdec', preg_split('/\s+/', $fields[0])),
            $fields[1] === '1' ? RTL : LTR,
            preg_split('/\s+/', $fields[3]),
            $fields[4] === '' ? [] : array_map('intval', preg_split('/\s+/', $fields[4])),
        );
        if (! is_null($differs)) {
            $failures[] = "line {$number}: {$differs}";
        }
    }
    gzclose($file);

    expect($cases)->toBe(91679)
        ->and(array_slice($failures, 0, 5))->toBe([]);
})->with('text orderers');

it('answers a mixed paragraph\'s stretches in the order of the text, and its line in the order drawn', function (string $driver): void {
    // "abc אבג", left to right: abc and the space at 0 (N1), the Hebrew at 1; the space joins the Latin run.
    // "אב 12", right to left: the Hebrew and the space at 1, the digits at 2; L2 draws the digits first, and the
    // digits join the Hebrew run.
    $ltr = textOrderer($driver)->order("abc \u{5D0}\u{5D1}\u{5D2}", LTR);
    $rtl = textOrderer($driver)->order("\u{5D0}\u{5D1} 12", RTL);

    expect($ltr->stretches())->toBe([[0, 4, LTR, 'Latn'], [4, 10, RTL, 'Hebr']])
        ->and($ltr->line(0, 10))->toBe([[0, 4, LTR], [4, 10, RTL]])
        ->and($rtl->stretches())->toBe([[0, 5, RTL, 'Hebr'], [5, 7, LTR, 'Hebr']])
        ->and($rtl->line(0, 7))->toBe([[5, 7, LTR], [0, 5, RTL]]);
})->with('text orderers');

it('takes a line\'s trailing whitespace to the paragraph direction, and not the paragraph\'s', function (string $driver): void {
    // "ab ", right to left: ab at 2; the space at 1 (N1, between L and eos R). L1 takes the space at a line's end to
    // the paragraph level, so the line draws it first; a line that ends before it is ab alone.
    $ordered = textOrderer($driver)->order('ab ', RTL);

    expect($ordered->stretches())->toBe([[0, 2, LTR, 'Latn'], [2, 3, RTL, 'Latn']])
        ->and($ordered->line(0, 3))->toBe([[2, 3, RTL], [0, 2, LTR]])
        ->and($ordered->line(0, 2))->toBe([[0, 2, LTR]]);
})->with('text orderers');

it('orders each paragraph a line crosses by itself, in the order of the text', function (string $driver): void {
    // א at 1; U+2029, three bytes, ends the paragraph at its level, 0; b is a paragraph of its own.
    $ordered = textOrderer($driver)->order("\u{5D0}\u{2029}b", LTR);

    expect($ordered->line(0, 6))->toBe([[0, 2, RTL], [2, 5, LTR], [5, 6, LTR]])
        ->and($ordered->line(2, 6))->toBe([[2, 5, LTR], [5, 6, LTR]]);
})->with('text orderers');

it('runs scripts with common and inherited characters joining, and a closing bracket taking its opening one\'s', function (string $driver): void {
    // "α (a) β": the space and the opening bracket join the Greek run; a starts a Latin run; the closing bracket takes
    // the Greek its pair recorded, and β joins it. "(a)" is Latin throughout; "e" and its accent one Latin run.
    $stretches = static fn (string $text): array => textOrderer($driver)->order($text, LTR)->stretches();

    expect($stretches("\u{3B1} (a) \u{3B2}"))->toBe([[0, 4, LTR, 'Grek'], [4, 5, LTR, 'Latn'], [5, 9, LTR, 'Grek']])
        ->and($stretches('(a)'))->toBe([[0, 3, LTR, 'Latn']])
        ->and($stretches("e\u{301}"))->toBe([[0, 3, LTR, 'Latn']])
        ->and($stretches('12 !'))->toBe([[0, 4, LTR, 'Zyyy']]);
})->with('text orderers');

it('runs scripts by Script_Extensions, a run keeping the scripts its characters share', function (string $driver): void {
    // The danda's set holds Deva and not Latn: after a it starts a run, which क narrows to Deva; alone it is its set's
    // first, Beng. The prolonged sound mark's set is Hira and Kana: it joins カ, and alone it is Hira. The tatweel's
    // set holds Arab, so it joins ب.
    $stretches = static fn (string $text): array => textOrderer($driver)->order($text, LTR)->stretches();

    expect($stretches("a\u{964}\u{915}"))->toBe([[0, 1, LTR, 'Latn'], [1, 7, LTR, 'Deva']])
        ->and($stretches("\u{915}\u{964}"))->toBe([[0, 6, LTR, 'Deva']])
        ->and($stretches("a\u{964}"))->toBe([[0, 1, LTR, 'Latn'], [1, 4, LTR, 'Beng']])
        ->and($stretches("\u{30AB}\u{30FC}a"))->toBe([[0, 6, LTR, 'Kana'], [6, 7, LTR, 'Latn']])
        ->and($stretches("a\u{30FC}"))->toBe([[0, 1, LTR, 'Latn'], [1, 4, LTR, 'Hira']])
        ->and(textOrderer($driver)->order("\u{628}\u{640}", RTL)->stretches())->toBe([[0, 4, RTL, 'Arab']]);
})->with('text orderers');

it('never starts a run at a combining mark, and gives a common run the script of its first mark', function (string $driver): void {
    // The Devanagari vowel sign, Mc, joins a's Latin run; the Hebrew hiriq, Mn, gives the hyphen's common run Hebr.
    $stretches = static fn (string $text): array => textOrderer($driver)->order($text, LTR)->stretches();

    expect($stretches("a\u{93F}"))->toBe([[0, 4, LTR, 'Latn']])
        ->and($stretches("-\u{5B4}"))->toBe([[0, 3, LTR, 'Hebr']]);
})->with('text orderers');

it('cuts a stretch at each paragraph\'s end', function (string $driver): void {
    // U+2029 ends the first paragraph at its level, 0, and b, in the same script and level, is a stretch of its own.
    expect(textOrderer($driver)->order("a\u{2029}b", LTR)->stretches())->toBe([[0, 4, LTR, 'Latn'], [4, 5, LTR, 'Latn']]);
})->with('text orderers');

it('ends one paragraph at a carriage return and the line feed after it', function (string $driver): void {
    // "a\r\nb" is two paragraphs, not three: the line feed is in the first, with the carriage return. A carriage
    // return alone, or a line feed alone, ends one.
    $ordered = textOrderer($driver)->order("a\r\nb", LTR);

    expect($ordered->stretches())->toBe([[0, 3, LTR, 'Latn'], [3, 4, LTR, 'Latn']])
        ->and($ordered->line(0, 4))->toBe([[0, 3, LTR], [3, 4, LTR]])
        ->and(textOrderer($driver)->order("a\rb\nc", LTR)->stretches())->toBe([[0, 2, LTR, 'Latn'], [2, 4, LTR, 'Latn'], [4, 5, LTR, 'Latn']]);
})->with('text orderers');

it('answers nothing for no text, and an empty line', function (string $driver): void {
    $ordered = textOrderer($driver)->order('', RTL);

    expect([$ordered->stretches(), $ordered->line(0, 0)])->toBe([[], []])
        ->and(textOrderer($driver)->order('ab', LTR)->line(1, 1))->toBe([]);
})->with('text orderers');

it('refuses a text that is not UTF-8, and a line outside the text or inside a character', function (string $driver): void {
    $ordered = textOrderer($driver)->order("\u{3B1}b", LTR);

    expect(fn () => textOrderer($driver)->order("a\xFFb", LTR))->toThrow(TypographyException::class, 'A text to order is UTF-8.')
        ->and(fn () => $ordered->line(1, 3))->toThrow(TypographyException::class, 'A line starts and ends at a character; byte 1 is inside one.')
        ->and(fn () => $ordered->line(0, 1))->toThrow(TypographyException::class, 'A line starts and ends at a character; byte 1 is inside one.')
        ->and(fn () => $ordered->line(-1, 2))->toThrow(TypographyException::class, "A line is a range of the paragraph's bytes 0 to 3, got -1 to 2.")
        ->and(fn () => $ordered->line(2, 4))->toThrow(TypographyException::class, "A line is a range of the paragraph's bytes 0 to 3, got 2 to 4.");
})->with('text orderers');
