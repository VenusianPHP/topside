<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

final readonly class SaveAnswered
{
    public function __construct(
        public string $window,
        public ?string $path,
    ) {}
}
