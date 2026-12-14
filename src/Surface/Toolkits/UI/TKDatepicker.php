<?php

namespace Surface\Toolkits\UI;

use DateTimeImmutable;
use Surface\Contracts\Toolkits\WindowKit;
use Surface\Contracts\Toolkits\UI\TKDatepicker as DatepickerContract;
use Surface\Contracts\Toolkits\Mail\Views\DateChanged;

abstract class TKDatepicker extends TKPrimitive implements DatepickerContract
{
    protected DateTimeImmutable $date;

    public function __construct(
        string $name,
        WindowKit $kit,
        ?TKPrimitiveGroup $parent = null,
        ?DateTimeImmutable $date = null,
    ) {
        $this->date = $date ?? new DateTimeImmutable();

        parent::__construct($name, $kit, $parent);
    }

    abstract protected function applyDate(DateTimeImmutable $date): void;

    public function date(): DateTimeImmutable { return $this->date; }

    public function setDate(DateTimeImmutable $date): static
    {
        $this->guardLive();
        if ($this->date != $date) {
            $this->date = $date;
            $this->quietly(fn () => $this->applyDate($date));
        }

        return $this;
    }

    protected function changed(DateTimeImmutable $date): void
    {
        if ($this->date->format('Y-m-d') === $date->format('Y-m-d')) {
            return;
        }

        $this->date = $date;
        $this->post(new DateChanged($this->kit->name(), $this->path(), $this->uuid(), $date));
    }
}
