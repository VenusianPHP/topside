<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

final readonly class WindowFocused
{
    public function __construct(
        public string $window,
    ) {}
}
