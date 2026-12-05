<?php

namespace Surface\NutsAndBolts;

use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;

/** What a font is asked for by: family names in order of preference, a weight and a slant. */
readonly class FontRequest
{
    /**
     * @param list<string> $families
     * @param int $weight 1 to 1000, 400 regular, 700 bold
     *
     * @throws TypographyException When no family is named, a name is empty or has a NUL byte, or the weight is outside
     *                             1 to 1000.
     */
    public function __construct(
        public array $families,
        public int $weight = 400,
        public FontSlant $slant = FontSlant::UPRIGHT,
    ) {
        if ($families === [] || ! array_is_list($families)) {
            throw new TypographyException('A font request names at least one family, as a list.');
        }
        foreach ($families as $family) {
            if (! is_string($family) || trim($family) === '' || str_contains($family, "\0")) {
                throw new TypographyException("A font request's families are strings that are not empty and have no NUL byte.");
            }
        }
        if ($weight < 1 || $weight > 1000) {
            throw new TypographyException("A font weight is 1 to 1000, got {$weight}.");
        }
    }

    /** One string for each distinct request. */
    public function key(): string
    {
        return implode(',', array_map('strtolower', $this->families))."|{$this->weight}|{$this->slant->value}";
    }
}
