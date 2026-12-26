<?php

namespace Surface\Toolkits\UI;

use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TextRun;
use Surface\Contracts\Toolkits\UI\TKLabel as LabelContract;

abstract class TKLabel extends TKPrimitive implements LabelContract
{
    protected string $text;

    /** @var list<TextRun> */
    protected array $runs = [];

    protected bool $truncated = false;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        string $text = '',
    ) {
        $this->text = $text;

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyText(string $text): void;

    /**
     * Cuts text too long for the label to one line ending in an ellipsis, or lets it run as its
     * style says. A toolkit whose label cannot be cut leaves this as it is.
     */
    protected function applyTruncated(bool $truncated): void {}

    /**
     * @param list<TextRun> $runs
     */
    protected function applyRuns(array $runs): void
    {
        $plain = implode('', array_map(static fn(TextRun $run): string => $run->text, $runs));
        $this->quietly(fn () => $this->applyText($plain));
    }

    public function truncated(): bool
    {
        return $this->truncated;
    }

    public function setTruncated(bool $truncated): static
    {
        $this->guardLive();

        if ($this->truncated !== $truncated) {
            $this->truncated = $truncated;
            $this->quietly(fn () => $this->applyTruncated($truncated));
        }

        return $this;
    }

    public function text(): string
    {
        return $this->text;
    }

    public function setText(string $text): static
    {
        $this->guardLive();

        if ($this->text !== $text || $this->runs !== []) {
            $this->text = $text;
            $this->runs = [];
            $this->quietly(fn () => $this->applyText($text));
        }

        return $this;
    }

    /**
     * @return list<TextRun>
     */
    public function runs(): array
    {
        return $this->runs;
    }

    /**
     * @param list<TextRun> $runs
     */
    public function setRuns(array $runs): static
    {
        $this->guardLive();

        if ($this->runs != $runs) {
            $this->runs = array_values($runs);
            $this->text = implode('', array_map(static fn(TextRun $run): string => $run->text, $this->runs));
            $this->quietly(fn () => $this->applyRuns($this->runs));
        }

        return $this;
    }
}
