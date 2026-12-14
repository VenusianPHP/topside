<?php

namespace Surface\Contracts\Toolkits\Mail;

final readonly class WindowClosed
{
    public function __construct(
        public string $window,
    ) {}
}
