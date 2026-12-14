<?php

namespace Surface\Contracts\Toolkits\Mail;

final readonly class QuitRequested
{
    public function __construct(
        public ?string $window = null,
    ) {}
}
