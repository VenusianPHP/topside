<?php

namespace Surface\Contracts\Toolkits\UI;

use DateTimeImmutable;

interface TKDatepicker extends TKPrimitive
{
    public function date(): DateTimeImmutable;

    public function setDate(DateTimeImmutable $date): static;
}
