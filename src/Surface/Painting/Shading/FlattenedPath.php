<?php

namespace Surface\Painting\Shading;

use WeakMap;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\Stroke;

/**
 * A path as a shader painter keeps it: its contours flattened, and the outlines of its strokes, for
 * each scale it is drawn at. Scales are taken in powers of two, so a path is cut again only when the
 * scale it is drawn at doubles or halves, and its lines stay within a quarter of a pixel.
 */
final class FlattenedPath
{
    /** @var array<int, list<array{points: list<array{0: float, 1: float}>, closed: bool}>> by the scale's power of two */
    private array $contours = [];

    /** @var WeakMap<Stroke, array<int, list<list<array{0: float, 1: float}>>>> */
    private WeakMap $outlines;

    public function __construct(
        public readonly Path $path,
    ) {
        $this->outlines = new WeakMap();
    }

    /**
     * @return list<array{points: list<array{0: float, 1: float}>, closed: bool}>
     */
    public function contours(float $scale): array
    {
        $power = self::power($scale);

        return $this->contours[$power] ??= PathFlattener::flatten($this->path, self::tolerance($power));
    }

    /**
     * @return list<list<array{0: float, 1: float}>>
     */
    public function outline(Stroke $stroke, float $scale): array
    {
        $power = self::power($scale);
        $kept = $this->outlines[$stroke] ?? [];

        if (!isset($kept[$power])) {
            $kept[$power] = StrokeOutliner::outline($this->contours($scale), $stroke, self::tolerance($power));
            $this->outlines[$stroke] = $kept;
        }

        return $kept[$power];
    }

    private static function power(float $scale): int
    {
        return (int) ceil(log(max($scale, 1.0 / 64.0), 2.0));
    }

    private static function tolerance(int $power): float
    {
        return 0.25 / (2.0 ** $power);
    }
}
