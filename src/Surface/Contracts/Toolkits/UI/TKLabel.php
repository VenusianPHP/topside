<?php

namespace Surface\Contracts\Toolkits\UI;

interface TKLabel extends TKPrimitive
{
    public function text(): string;

    public function setText(string $text): static;

    /**
     * @return list<TextRun>
     */
    public function runs(): array;

    /**
     * @param list<TextRun> $runs
     */
    public function setRuns(array $runs): static;
}
