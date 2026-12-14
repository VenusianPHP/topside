<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

final readonly class WindowCloseRequested
{
    public function __construct(
        public string $window,
    ) {}
}
