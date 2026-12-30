<?php

namespace Surface\Contracts\Painting\Mail;

final readonly class PaintingFellBack
{
    public function __construct(public string $wanted, public string $used, public string $reason) {}
}
