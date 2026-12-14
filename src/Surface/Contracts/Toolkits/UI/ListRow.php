<?php

namespace Surface\Contracts\Toolkits\UI;

final readonly class ListRow
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $subtitle = null,
    ) {}
}
