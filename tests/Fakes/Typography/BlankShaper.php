<?php

namespace Venusian\Topside\Tests\Fakes\Typography;

use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\TextDirection;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\ShapedMemory;

/**
 * A shaper that writes no memory: it answers a run of one glyph for each byte of the range, whose memory lies nowhere,
 * for a typesetter that reads none. It writes down what it is asked.
 */
class BlankShaper implements FontShaper
{
    /** @var list<array{string, int, int, string, float, TextDirection, ?string, string}> */
    public array $shaped = [];

    public function shape(string $text, int $from, int $to, FontSource $source, float $size, TextDirection $direction, ?string $script, string $language): ShapedRun
    {
        $this->shaped[] = [$text, $from, $to, $source->key(), $size, $direction, $script, $language];

        return new class ($from, $to) implements ShapedRun {
            private readonly int $count;

            public function __construct(private readonly int $from, private readonly int $to)
            {
                $this->count = $to - $from;
            }

            public function from(): int
            {
                return $this->from;
            }

            public function to(): int
            {
                return $this->to;
            }

            public function count(): int
            {
                return $this->count;
            }

            public function memory(): ShapedMemory
            {
                return new ShapedMemory($this->count, 0, 4, 0, 4, 0, 4, 0, 4, 0, 4, 0, 4, 64, $this);
            }
        };
    }
}
