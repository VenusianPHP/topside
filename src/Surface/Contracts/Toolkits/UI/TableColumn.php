<?php

namespace Surface\Contracts\Toolkits\UI;

final readonly class TableColumn
{
    public function __construct(
        public string $id,
        public string $title,
        public ?int $width = null,
    ) {}
}
