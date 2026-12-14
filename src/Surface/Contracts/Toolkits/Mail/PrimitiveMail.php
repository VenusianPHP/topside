<?php

namespace Surface\Contracts\Toolkits\Mail;

interface PrimitiveMail
{
    public function window(): string;

    public function path(): string;

    public function uuid(): string;
}
