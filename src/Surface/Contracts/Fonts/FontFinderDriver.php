<?php

namespace Surface\Contracts\Fonts;

/**
 * A library that answers which font file on this machine a font's name means.
 */
interface FontFinderDriver
{
    public function bringOnline(): bool;

    public function takeOffline(): bool;

    public function online(): bool;

    /**
     * The font installed on this machine that the library answers for $name, a family name with
     * any style the library reads after it; null when the library is offline or answers none.
     */
    public function find(string $name): ?InstalledFont;
}
