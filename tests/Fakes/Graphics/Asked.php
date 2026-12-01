<?php

namespace Venusian\Topside\Tests\Fakes\Graphics;

/** Counts what a fake operand is asked, by the question's name. */
trait Asked
{
    /** @var array<string, int> */
    public array $asked = [];

    private function counted(string $question): void
    {
        $this->asked[$question] = ($this->asked[$question] ?? 0) + 1;
    }
}
