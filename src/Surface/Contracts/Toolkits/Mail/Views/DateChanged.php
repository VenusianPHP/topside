<?php

namespace Surface\Contracts\Toolkits\Mail\Views;

use DateTimeImmutable;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;

final readonly class DateChanged implements PrimitiveMail
{
    public function __construct(
        public string $window,
        public string $path,
        public string $uuid,
        public DateTimeImmutable $date,
    ) {}

    public function window(): string { return $this->window; }
    public function path(): string { return $this->path; }
    public function uuid(): string { return $this->uuid; }
}
