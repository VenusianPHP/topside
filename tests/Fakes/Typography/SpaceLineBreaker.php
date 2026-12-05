<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use FFI;
use Surface\Contracts\Typography\LineBreaker;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\BreakMemory;
use Surface\NutsAndBolts\BreakValues;
use Surface\Typography\Drivers\PHP\PHPMemory;

/**
 * A fake line breaker that breaks after a space (may = 1) and after a newline (must = 2), writing one byte for each
 * byte of the text into the BreakMemory the typesetter made.
 */
class SpaceLineBreaker implements LineBreaker
{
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
                    "\n" => "\x02",
                    default => "\x00",
                };
            }
            FFI::memcpy(PHPMemory::at($into->address, 'uint8_t'), $bytes, $length);
        }

        return new BreakValues(1, 2);
    }
}
