<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

final readonly class WindowFocusLost
{
    public function __construct(
        public string $window,
    ) {}
}
