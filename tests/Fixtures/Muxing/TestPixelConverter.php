<?php

namespace Venusian\Topside\Tests\Fixtures\Muxing;

use Closure;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Muxing\PixelConverter;
use Surface\Contracts\Muxing\PixelConversion;

/**
 * A pixel converter that keeps what it is asked to convert. It touches no memory unless a test gives it
 * a closure that does.
 */
class TestPixelConverter implements PixelConverter
{
    /** @var list<array{conversion: PixelConversion, source: PixelMemory, target: PixelMemory, area: Rect}> */
    public array $converted = [];

    public bool $released = false;

    /** @var list<PixelConversion> */
    private array $conversions;

    public ?Closure $writes = null;

    public function __construct(PixelConversion ...$conversions)
    {
        $this->conversions = array_values($conversions);
    }

    public function conversions(): array
    {
        return $this->conversions;
    }

    public function pitch(PixelConversion $conversion, int $width): int
    {
        return $width * 4;
    }

    public function convert(
        PixelConversion $conversion,
        SurfaceGeometry $size,
        PixelMemory $source,
        PixelMemory $target,
        Rect $area,
    ): bool {
        $this->converted[] = ['conversion' => $conversion, 'source' => $source, 'target' => $target, 'area' => $area];

        if (!is_null($this->writes)) {
            ($this->writes)($target, $area);
        }

        return true;
    }

    public function release(): void
    {
        $this->released = true;
    }
}
