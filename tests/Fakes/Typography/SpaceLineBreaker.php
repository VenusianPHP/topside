<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Closure;
use Surface\Contracts\Typography\CaretBreaker;
use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Venusian\Topside\Tests\Fakes\HeldMemory;

/**
 * A fake line breaker that breaks after a space (may = 1) and after a newline or a vertical tab (must = 2), writing one
 * byte for each byte of the text into the BreakMemory a HeldTypesetter made. A caret may stand after each character but
 * one an acute accent, U+0301, follows, and a word ends
 * where a space and a character that is not one meet, 1 for each. It writes down the texts it is asked the caret stops
 * and the words of.
 */
class SpaceLineBreaker implements CaretBreaker, LineBreaker
{
    /** @var list<array{string, string}> each call, 'stops' or 'words', and its text */
    public array $asked = [];

    public function breaks(string $text, string $language, BreakMemory $into): BreakValues
    {
        $length = strlen($text);
        if ($into->length < $length) {
            throw new TypographyException("Break memory holds {$into->length} bytes, need {$length}.");
        }
        if ($length > 0) {
            $bytes = '';
            for ($i = 0; $i < $length; $i++) {
                $bytes .= match ($text[$i]) {
                    ' ' => "\x01",
                    "\n", "\x0B" => "\x02",
                    default => "\x00",
                };
            }
            HeldMemory::write($into->address, $bytes);
        }

        return new BreakValues(1, 2);
    }

    public function stops(string $text, string $language, BreakMemory $into): int
    {
        $this->asked[] = ['stops', $text];

        return $this->write($text, $into, static fn (int $at): bool => $at === strlen($text) || ((ord($text[$at]) & 0xC0) !== 0x80 && substr($text, $at, 2) !== "\u{301}"));
    }

    public function words(string $text, string $language, BreakMemory $into): int
    {
        $this->asked[] = ['words', $text];

        return $this->write($text, $into, static fn (int $at): bool => $at === strlen($text) || ($text[$at - 1] === ' ') !== ($text[$at] === ' '));
    }

    /** Writes 1 for each byte that $ends answers true for, asked with the byte after it, and 0 for any other. */
    private function write(string $text, BreakMemory $into, Closure $ends): int
    {
        $bytes = '';
        for ($at = 1; $at <= strlen($text); $at++) {
            $bytes .= $ends($at) ? "\x01" : "\x00";
        }
        HeldMemory::write($into->address, $bytes);

        return 1;
    }
}
