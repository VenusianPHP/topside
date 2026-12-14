<?php

namespace Surface\Contracts\Images;

interface ImageBridge
{
    public function bringOnline(): bool;

    public function takeOffline(): bool;

    public function online(): bool;

    /**
     * The file at $path decoded by this library, one object for each file until it is released;
     * null when the file is not there or the library cannot read it.
     */
    public function image(string $path): ?DecodedImage;
}
