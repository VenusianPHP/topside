<?php

namespace Surface\Typography\Drivers\PHP;

/** A number in a refusal's words as the c drivers write it, so a php driver refuses in the same words. */
final class PHPNumber
{
    /**
     * C's %g: six significant digits with no trailing zeros, with an exponent of at least two digits where it is below
     * -4 or above 5; nan, inf and -inf for a number that is not finite.
     */
    public static function general(float $number): string
    {
        if (is_nan($number)) {
            return 'nan';
        }
        if (is_infinite($number)) {
            return $number < 0 ? '-inf' : 'inf';
        }
        [$mantissa, $exponent] = explode('e', sprintf('%.5e', $number));
        $exponent = (int) $exponent;
        $trim = static fn (string $digits): string => str_contains($digits, '.') ? rtrim(rtrim($digits, '0'), '.') : $digits;
        if ($exponent < -4 || $exponent > 5) {
            return $trim($mantissa).sprintf('e%s%02d', $exponent < 0 ? '-' : '+', abs($exponent));
        }

        return $trim(sprintf('%.'.(5 - $exponent).'f', $number));
    }
}
