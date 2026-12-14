<?php

namespace Surface\Contracts\Toolkits\Mail\Windows;

final readonly class WindowResized
{
    public function __construct(
        public string $window,
        public int $width,
        public int $height,
    ) {}
}
