<?php

namespace Venusian\Topside\Tests\Fakes\Images;

use stdClass;
use Surface\Contracts\Images\PixelConverter;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

/** A converter of the formats it is given alone. It writes nothing, and keeps what it was asked. */
class FakeConverter implements PixelConverter
{
    /** @var list<array{PixelMemory, FormatSpec, int, int, int, int}> */
    public array $converted = [];

    /** @var list<FormatSpec> */
    private array $writes;

    public function __construct(FormatSpec ...$writes)
    {
        $this->writes = $writes;
    }

    public function converts(FormatSpec $from, FormatSpec $to): bool
    {
        return array_any($this->writes, static fn (FormatSpec $format): bool => $format->equals($to));
    }

    public function convert(PixelMemory $from, FormatSpec $to, int $x, int $y, int $width, int $height): PixelMemory
    {
        $this->converted[] = [$from, $to, $x, $y, $width, $height];

        return new PixelMemory(4096 * count($this->converted), $width, $height, $width * 4, $to, new stdClass());
    }
}
