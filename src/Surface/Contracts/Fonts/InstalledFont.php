<?php

namespace Surface\Contracts\Fonts;

use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * What a font finder answered for a name: a font file on this machine, the family that file holds,
 * and whether that family is the one asked for or the nearest the machine has.
 */
final readonly class InstalledFont
{
    public function __construct(
        public FontSource $source,
        public string $family,
        public bool $stands_in = false,
    ) {}
}
