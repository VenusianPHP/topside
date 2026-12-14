<?php

namespace Surface\Contracts\Toolkits\UI;

final readonly class CollectionItem
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $image = null,
    ) {}
}
