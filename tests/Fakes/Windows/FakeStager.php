<?php

namespace Venusian\Topside\Tests\Fakes\Windows;

use Closure;
use LogicException;
use Surface\Contracts\Windows\Stager;
use Surface\Contracts\Windows\StagedWindow;

/**
 * A stager of the suite's own: it counts its pumps and records each window it opens. What open() answers is the
 * $opens closure's, given the title, width and height; without one it opens nothing.
 */
class FakeStager implements Stager
{
    public int $pumps = 0;

    /** @var list<StagedWindow> */
    public array $opened = [];

    private readonly Closure $opens;

    public function __construct(?Closure $opens = null)
    {
        $this->opens = $opens ?? static fn (): never => throw new LogicException('This fake stager was given no window to open.');
    }

    public function open(string $title, int $width, int $height): StagedWindow
    {
        return $this->opened[] = ($this->opens)($title, $width, $height);
    }

    public function pump(): void
    {
        $this->pumps++;
    }
}
