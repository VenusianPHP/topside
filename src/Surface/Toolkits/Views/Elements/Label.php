<?php

namespace Surface\Toolkits\Views\Elements;

use Surface\Contracts\Toolkits\UI\TextRun;
use Surface\Contracts\Toolkits\UI\TKLabel;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Label extends Element
{
    /** @var list<TextRun> */
    private array $runs = [];

    private bool $truncate = false;

    public function __construct(
        private string $text = '',
    ) {}

    public static function make(string $text = ''): self
    {
        return new self($text);
    }

    /**
     * @param list<TextRun> $runs
     */
    public function runs(array $runs): self
    {
        $this->runs = array_values($runs);

        return $this;
    }

    public function truncate(bool $truncate = true): self
    {
        $this->truncate = $truncate;

        return $this;
    }

    public function isTruncated(): bool
    {
        return $this->truncate;
    }

    public function kind(): string { return 'label'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive
    {
        return $parent->label($name, $this->text);
    }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);

        if ($primitive instanceof TKLabel) {
            if (!$before instanceof self || $before->truncate !== $this->truncate) {
                $primitive->setTruncated($this->truncate);
            }
            if ($this->runs !== []) {
                if (!$before instanceof self || $before->runs != $this->runs) {
                    $primitive->setRuns($this->runs);
                }
            } elseif (!$before instanceof self || $before->text !== $this->text || $before->runs !== []) {
                $primitive->setText($this->text);
            }
        }
    }
}
