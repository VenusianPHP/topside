<?php

namespace Surface\Contracts\Toolkits\Dialogs;

final readonly class SaveRequest
{
    public function __construct(
        public string $name = '',
        public ?string $title = null,
        public ?string $folder = null,
    ) {}
}
