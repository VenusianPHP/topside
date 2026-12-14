<?php

namespace Surface\Painting\Testing;

use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\RecordedCommands;

/**
 * One painting test scene: a finished command recording (plus an optional second recording for
 * partial-repaint testing) and the sample points that verify its output.
 */
final readonly class PaintingScene
{
    /**
     * @param list<SamplePoint> $points
     * @param list<Rect> $changed
     */
    public function __construct(
        public string $name,
        public int $width,
        public int $height,
        public RecordedCommands $buffer,
        public array $points,
        public ?RecordedCommands $second_buffer = null,
        public array $changed = [],
    ) {}
}
