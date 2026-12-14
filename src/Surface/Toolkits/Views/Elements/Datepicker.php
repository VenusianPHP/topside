<?php

namespace Surface\Toolkits\Views\Elements;

use Closure;
use DateTimeImmutable;
use Surface\Contracts\Toolkits\UI\TKDatepicker;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;

final class Datepicker extends Element
{
    public function __construct(
        private ?DateTimeImmutable $date = null,
    ) {}

    public static function make(?DateTimeImmutable $date = null): self { return new self($date); }

    public function onChange(Closure $handler): self { $this->handlers['change'] = $handler; return $this; }

    public function kind(): string { return 'datepicker'; }

    public function build(TKPrimitiveGroup $parent, string $name): TKPrimitive { return $parent->datepicker($name, $this->date); }

    public function apply(TKPrimitive $primitive, ?Element $before): void
    {
        parent::apply($primitive, $before);
        if ($primitive instanceof TKDatepicker && !is_null($this->date) && (!$before instanceof self || $before->date != $this->date)) {
            $primitive->setDate($this->date);
        }
    }
}
