<?php

namespace Venusian\Topside\Tests\Fakes\Images;

use Surface\Contracts\Images\ImageDecoder;
use Surface\Engines\PixelMemory;

/** Answers the memory it is given, whatever the file, and keeps the paths it was asked for. */
final class FakeDecoder implements ImageDecoder
{
    /** @var list<string> */
    public array $decoded = [];

    public function __construct(private readonly PixelMemory $memory) {}

    public function decode(string $path): PixelMemory
    {
        $this->decoded[] = $path;

        return $this->memory;
    }
}
