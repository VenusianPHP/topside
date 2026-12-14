<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

final readonly class AlertAnswered
{
    public function __construct(
        public string $window,
        public int $button,
    ) {}
}
