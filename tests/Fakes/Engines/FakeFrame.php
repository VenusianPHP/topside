<?php

namespace Venusian\Topside\Tests\Fakes\Engines;

use RuntimeException;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\EngineException;

/**
 * A frame that holds nothing: it gives itself in each form it names, or $memory for pixel memory, and counts what it
 * is asked to give. A broken one throws when asked its size, its forms or to give; one that refuses to give throws
 * only when asked to give.
 */
class FakeFrame implements Frame
{
    public bool $released = false;

    /** @var list<string> each form it was asked to give, in order */
    public array $given = [];

    /** @param list<class-string> $gives */
    public function __construct(
        public array $gives = [FakeFrame::class],
        public int $width = 4,
        public int $height = 3,
        public bool $broken = false,
        public ?object $memory = null,
        public bool $refusesToGive = false,
    ) {}

    public function size(): array
    {
        if ($this->broken) {
            throw new RuntimeException('This frame is broken.');
        }

        return [$this->width, $this->height];
    }

    public function scale(): float
    {
        return 1.0;
    }

    public function gives(): array
    {
        if ($this->broken) {
            throw new RuntimeException('This frame is broken.');
        }

        return $this->gives;
    }

    public function give(string $form): object
    {
        $this->given[] = $form;
        if ($this->broken || $this->refusesToGive) {
            throw new RuntimeException('This frame is broken.');
        }
        if (! in_array($form, $this->gives, true)) {
            throw EngineException::formNotGiven($form, $this->gives);
        }

        return $form === PixelMemory::class && ! is_null($this->memory) ? $this->memory : $this;
    }

    public function release(): void
    {
        $this->released = true;
    }
}
